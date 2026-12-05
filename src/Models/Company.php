<?php

namespace Unico\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Unico\Core\Concerns\UsesCoreConnection;

/** Il tenant: l'azienda che usa la suite. */
class Company extends Model
{
    use SoftDeletes, UsesCoreConnection;

    /** docnumber del Document con firma e timbro del titolare, apposti sotto le nomine. */
    public const SIGNATURE_DOCNUMBER = 'FIRMA_TIMBRO';

    protected $table = 'companies';

    protected $guarded = ['id'];

    protected $hidden = ['db_password'];

    protected function casts(): array
    {
        return [
            'db_password' => 'encrypted',
            'preventivatore_passkey' => 'encrypted',
            'istruttoria_passkey' => 'encrypted',
            'crm_config' => 'encrypted:array',
            'oam_at' => 'date',
            'ivass_at' => 'date',
            'is_trial' => 'boolean',
            'trialend_at' => 'date',
            'trial_activated_at' => 'date',
            'activated_at' => 'date',
            'crm_last_activation' => 'datetime',
            'call_last_activation' => 'datetime',
        ];
    }

    /** Capogruppo (holding), se l'azienda fa parte di un gruppo. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Aziende controllate dalla capogruppo. */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'company_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** Document (con media) che rappresenta firma e timbro del titolare. */
    public function signatureDocument(): ?Document
    {
        return $this->documents()->where('docnumber', self::SIGNATURE_DOCNUMBER)->latest('id')->first();
    }

    /** Firma e timbro come data URI, per i PDF (Dompdf non legge i dischi privati). */
    public function signatureStampDataUri(): ?string
    {
        $media = $this->signatureDocument()?->getFirstMedia(Document::COLLECTION);
        $path = $media?->getPath();

        if (! $path || ! is_file($path)) {
            return null;
        }

        return 'data:'.$media->mime_type.';base64,'.base64_encode((string) file_get_contents($path));
    }

    /** Archivio file documenti: `local`, `google_drive` o `sharepoint`. */
    public function documentsStorage(): string
    {
        return filled($this->documents_storage) ? (string) $this->documents_storage : 'local';
    }

    public function usesGoogleDriveStorage(): bool
    {
        return $this->documentsStorage() === 'google_drive';
    }

    public function usesSharePointStorage(): bool
    {
        return $this->documentsStorage() === 'sharepoint';
    }
}
