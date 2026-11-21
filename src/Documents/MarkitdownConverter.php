<?php

namespace Unico\Core\Documents;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * Converte in Markdown i documenti che l'API Claude non legge in modo nativo (Word, Excel, PowerPoint, OpenDocument, HTML, RTF, EPUB),
 * con il programma `markitdown`, prima di mandarli all'AI. PDF e immagini restano quelli che sono: l'AI li legge con la visione
 * (firme, timbri e scansioni non si leggono dal solo testo).
 */
class MarkitdownConverter
{
    private const EXTENSIONS = ['docx', 'doc', 'xlsx', 'xls', 'pptx', 'ppt', 'odt', 'ods', 'odp', 'rtf', 'html', 'htm', 'epub', 'pdf'];

    private const MIME_EXTENSIONS = [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.oasis.opendocument.text' => 'odt',
        'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
        'application/vnd.oasis.opendocument.presentation' => 'odp',
        'application/rtf' => 'rtf',
        'text/rtf' => 'rtf',
        'text/html' => 'html',
        'application/epub+zip' => 'epub',
    ];

    public function __construct(
        private string $binary = '/usr/local/bin/markitdown',
        private int $timeout = 60,
        private int $maxChars = 60000,
    ) {}

    public static function make(): self
    {
        return new self(
            (string) config('unico-core.documents.markitdown.binary', '/usr/local/bin/markitdown'),
            (int) config('unico-core.documents.markitdown.timeout', 60),
            (int) config('unico-core.documents.markitdown.max_chars', 60000),
        );
    }

    /** Nome fittizio con l'estensione giusta per un tipo MIME che si sa convertire; null negli altri casi. */
    public static function nameForMime(string $mime): ?string
    {
        $extension = self::MIME_EXTENSIONS[strtolower(trim(explode(';', $mime)[0]))] ?? null;

        return $extension === null ? null : 'document.'.$extension;
    }

    public function supports(string $fileName): bool
    {
        return in_array(strtolower(pathinfo($fileName, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /** Markdown del documento, troncato a `max_chars`; null se il formato non è supportato o la conversione fallisce. */
    public function toMarkdown(string $bytes, string $fileName): ?string
    {
        if (! $this->supports($fileName)) {
            return null;
        }

        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $directory = sys_get_temp_dir().'/markitdown-'.bin2hex(random_bytes(8));
        $path = $directory.'/document.'.$extension;

        try {
            mkdir($directory, 0700);
            file_put_contents($path, $bytes);

            $process = new Process([$this->binary, $path]);
            $process->setTimeout($this->timeout);
            $process->run();

            if (! $process->isSuccessful()) {
                return null;
            }

            $text = trim($process->getOutput());

            return $text === '' ? null : mb_substr($text, 0, $this->maxChars);
        } catch (Throwable) {
            return null;
        } finally {
            @unlink($path);
            @rmdir($directory);
        }
    }
}
