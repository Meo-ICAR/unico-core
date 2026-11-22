<?php

namespace Unico\Core\Documents;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * Pagine di un PDF come immagini JPEG ridotte (lato lungo `vision_max_side`, default 1568 px) per l'AI in visione: una scansione da 11 MB
 * mandata intera pesa circa 18.000 token a pagina, la stessa pagina ridotta circa 1.500. Si mandano solo le pagine che servono al tipo di
 * documento (`vision_pages`: [prime N, ultime M]).
 */
class PdfPageRenderer
{
    public function __construct(
        private int $maxSide = 1568,
        private int $quality = 80,
        private int $timeout = 90,
        private array $pages = [],
    ) {}

    public static function make(): self
    {
        $c = (array) config('unico-core.documents.pdf_local', []);

        return new self((int) ($c['vision_max_side'] ?? 1568), (int) ($c['vision_quality'] ?? 80), (int) ($c['timeout'] ?? 90), (array) ($c['vision_pages'] ?? []));
    }

    /** @return list<string>|null JPEG in base64, nell'ordine delle pagine; null se il PDF non si può rendere */
    public function render(string $bytes, ?string $kind = null): ?array
    {
        $directory = sys_get_temp_dir().'/pdfpages-'.bin2hex(random_bytes(8));

        try {
            mkdir($directory, 0700);
            $path = $directory.'/document.pdf';
            file_put_contents($path, $bytes);

            $total = $this->pageCount($path);

            if ($total === null || $total < 1) {
                return null;
            }

            $images = [];

            foreach ($this->select($total, $kind) as $page) {
                $out = $directory.'/p'.$page;
                $this->run(['pdftoppm', '-jpeg', '-jpegopt', 'quality='.$this->quality, '-scale-to', (string) $this->maxSide, '-f', (string) $page, '-l', (string) $page, '-singlefile', $path, $out]);

                if (is_file($out.'.jpg')) {
                    $images[] = base64_encode((string) file_get_contents($out.'.jpg'));
                }
            }

            return $images === [] ? null : $images;
        } catch (Throwable) {
            return null;
        } finally {
            foreach (glob($directory.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($directory);
        }
    }

    /** @return list<int> pagine (da 1) da mandare: le prime N e le ultime M del tipo, senza doppioni */
    public function select(int $total, ?string $kind): array
    {
        [$first, $last] = $this->pages[$kind] ?? $this->pages['default'] ?? [4, 0];
        $pages = array_merge(range(1, min($total, max(0, (int) $first))), $last > 0 ? range(max(1, $total - (int) $last + 1), $total) : []);

        return array_values(array_unique($pages));
    }

    private function pageCount(string $path): ?int
    {
        $info = $this->run(['pdfinfo', $path]);

        return $info !== null && preg_match('/^Pages:\s+(\d+)/m', $info, $m) ? (int) $m[1] : null;
    }

    /** @param list<string> $command */
    private function run(array $command): ?string
    {
        $process = new Process($command);
        $process->setTimeout($this->timeout);
        $process->run();

        return $process->isSuccessful() ? $process->getOutput() : null;
    }
}
