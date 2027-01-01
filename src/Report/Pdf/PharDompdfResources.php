<?php

declare(strict_types=1);

namespace PierreArthur\SyliusUpgradeAnalyzer\Report\Pdf;

use Dompdf\Options;
use PierreArthur\SyliusUpgradeAnalyzer\Exception\PdfGenerationException;

/**
 * dompdf résout ses polices et sa feuille de style avec realpath(), qui ne
 * fonctionne pas sur phar://. Chaque rendu dispose de son propre répertoire.
 *
 * @internal
 */
final class PharDompdfResources
{
    private readonly string $root;

    public function __construct()
    {
        $this->root = sys_get_temp_dir() . '/sylius-pdf-' . bin2hex(random_bytes(12));
        if (!@mkdir($this->root, 0700)) {
            throw new PdfGenerationException('Impossible de créer le répertoire temporaire du rapport PDF.');
        }
    }

    public function configure(Options $options, string $source): void
    {
        $fonts = $this->root . '/lib/fonts';
        if (!mkdir($fonts, 0700, true) || !mkdir($this->root . '/lib/res', 0700)) {
            throw new PdfGenerationException('Impossible de préparer les répertoires de dompdf.');
        }

        $this->copy($source, 'lib/res/html.css');
        $this->copy($source, 'lib/fonts/installed-fonts.dist.json');
        foreach (new \DirectoryIterator($source . '/lib/fonts') as $font) {
            if (in_array($font->getExtension(), ['afm', 'ufm', 'ttf'], true)) {
                $this->copy($source, 'lib/fonts/' . $font->getFilename());
            }
        }

        $options->setRootDir($this->root);
        $options->setChroot([$this->root]);
        $options->setFontDir($fonts);
        $options->setFontCache($fonts);
    }

    public function remove(): void
    {
        // Sous Windows, php-font-lib peut garder les polices ouvertes via des références circulaires.
        if (PHP_OS_FAMILY === 'Windows') {
            gc_collect_cycles();
        }

        // Le cache de métriques contient aussi les fichiers créés pendant le rendu.
        foreach (['/lib/fonts', '/lib/res', '/lib', ''] as $suffix) {
            $directory = $this->root . $suffix;
            if (!is_dir($directory)) {
                continue;
            }
            foreach (scandir($directory) ?: [] as $name) {
                $path = $directory . '/' . $name;
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($directory);
        }
    }

    private function copy(string $source, string $path): void
    {
        if (!@copy($source . '/' . $path, $this->root . '/' . $path)) {
            throw new PdfGenerationException(sprintf('Impossible de copier la ressource dompdf « %s ».', $path));
        }
    }
}
