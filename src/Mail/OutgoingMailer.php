<?php

namespace Unico\Core\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Transport\Smtp\Auth\XOAuth2Authenticator;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Unico\Core\Models\MailAccount;

/**
 * Invia una Mailable con le credenziali SMTP della casella, così il messaggio parte
 * davvero dall'indirizzo della company. Il mailer è registrato al volo nella config
 * runtime, senza scrivere nulla su disco.
 */
class OutgoingMailer
{
    /** @param string|null $fromName Nome del mittente; se nullo si usa il nome della casella */
    public function send(MailAccount $account, string $to, Mailable $mailable, ?string $fromName = null): void
    {
        if ($account->canSendWithOAuth()) {
            $this->sendWithOAuth($account, $to, $mailable, $fromName);

            return;
        }

        if (! $account->hasSmtpConfigured()) {
            throw new RuntimeException(
                "Casella #{$account->id} ({$account->email_address}): configurazione SMTP mancante, impossibile inviare come questa casella."
            );
        }

        $mailerName = 'mail_account_'.$account->id;

        config(["mail.mailers.{$mailerName}" => [
            'transport' => 'smtp',
            'host' => $account->smtp_host,
            'port' => $account->smtp_port ?: 587,
            'encryption' => $this->normalizeEncryption($account->smtp_encryption),
            'username' => $account->smtp_username ?: $account->email_address,
            'password' => $account->smtp_password,
        ]]);

        $mailable->from($account->email_address, $fromName ?? $account->name ?? $account->company?->name);

        Mail::mailer($mailerName)->to($to)->send($mailable);
    }

    /**
     * Microsoft 365 con OAuth2: SMTP su smtp.office365.com con XOAUTH2 e l'access token (rinnovato se scaduto).
     * Il token deve avere il permesso SMTP.Send e la casella l'«SMTP autenticato» abilitato nel tenant.
     */
    private function sendWithOAuth(MailAccount $account, string $to, Mailable $mailable, ?string $fromName): void
    {
        (new ImapConnectionFactory)->refreshTokenIfNeeded($account);

        $name = 'mail_account_oauth_'.$account->id;
        $transport = self::oauthTransport($account);

        Mail::extend($name, fn () => $transport);
        config(["mail.mailers.{$name}" => ['transport' => $name]]);
        Mail::purge($name);

        $mailable->from($account->email_address, $fromName ?? $account->name ?? $account->company?->name);

        Mail::mailer($name)->to($to)->send($mailable);
    }

    /** Trasporto SMTP con autenticazione XOAUTH2 (nessun tentativo con password). */
    public static function oauthTransport(MailAccount $account): EsmtpTransport
    {
        $transport = new EsmtpTransport($account->smtp_host ?: 'smtp.office365.com', $account->smtp_port ?: 587, false);
        $transport->setUsername($account->smtp_username ?: $account->email_address);
        $transport->setPassword((string) $account->access_token);
        $transport->setAuthenticators([new XOAuth2Authenticator]);

        return $transport;
    }

    private function normalizeEncryption(?string $encryption): ?string
    {
        return match ($encryption) {
            null, '', 'none', 'false' => null,
            default => $encryption,
        };
    }
}
