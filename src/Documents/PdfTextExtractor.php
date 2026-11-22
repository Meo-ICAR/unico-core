<?php

namespace Unico\Core\Documents;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * Testo di un PDF senza l'API: prima il livello di testo (markitdown, poi pdftotext), poi l'OCR delle pagine (pdftoppm + tesseract).
 * Restituisce null se non esce abbastanza testo: a quel punto decide chi chiama (escalation all'AI in visione).
 */
class PdfTextExtractor
{
    public function __construct(
        private int $minChars = 200,
        private bool $ocr = true,
        private string $ocrLang = 'ita+eng',
        private int $ocrPages = 6,
        private int $timeout = 90,
    ) {}

    public static function make(): self
    {
        $c = (array) config('unico-core.documents.pdf_local', []);

        return new self((int) ($c['min_chars'] ?? 200), (bool) ($c['ocr'] ?? false), (string) ($c['ocr_lang'] ?? 'ita+eng'), (int) ($c['ocr_pages'] ?? 6), (int) ($c['timeout'] ?? 90));
    }

    /** @return array{text: string, method: string}|null metodo: markitdown, pdftotext o ocr */
    public function extract(string $bytes): ?array
    {
        $directory = sys_get_temp_dir().'/pdftext-'.bin2hex(random_bytes(8));

        try {
            mkdir($directory, 0700);
            $path = $directory.'/document.pdf';
            file_put_contents($path, $bytes);

            $markdown = MarkitdownConverter::make()->toMarkdown($bytes, 'document.pdf');

            if ($this->enough($markdown)) {
                return ['text' => $markdown, 'method' => 'markitdown'];
            }

            $text = $this->run(['pdftotext', '-layout', $path, '-']);

            if ($this->enough($text)) {
                return ['text' => $text, 'method' => 'pdftotext'];
            }

            return $this->ocr ? $this->ocrPages($path, $directory) : null;
        } catch (Throwable) {
            return null;
        } finally {
            foreach (glob($directory.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($directory);
        }
    }

    /** @return array{text: string, method: string}|null */
    private function ocrPages(string $path, string $directory): ?array
    {
        $this->run(['pdftoppm', '-r', '200', '-l', (string) $this->ocrPages, '-png', $path, $directory.'/page']);
        $pages = glob($directory.'/page*.png') ?: [];
        sort($pages);
        $text = '';

        foreach ($pages as $page) {
            $text .= ($this->run(['tesseract', $page, 'stdout', '-l', $this->ocrLang]) ?? '')."\n";
        }

        return $this->enough($text) ? ['text' => trim($text), 'method' => 'ocr'] : null;
    }

    private function enough(?string $text): bool
    {
        return $text !== null && mb_strlen(preg_replace('/\s+/', '', $text) ?? '') >= $this->minChars;
    }

    /** @param list<string> $command */
    private function run(array $command): ?string
    {
        $process = new Process($command);
        $process->setTimeout($this->timeout);
        $process->run();

        return $process->isSuccessful() ? trim($process->getOutput()) : null;
    }
}
