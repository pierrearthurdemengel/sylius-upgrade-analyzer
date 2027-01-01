<?php

declare(strict_types=1);

namespace PierreArthur\SyliusUpgradeAnalyzer\Tests\Unit\Report\Pdf;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use PierreArthur\SyliusUpgradeAnalyzer\Exception\PdfGenerationException;
use PierreArthur\SyliusUpgradeAnalyzer\Report\Pdf\PdfRenderer;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Construit un PHAR minimal avec le même script que la distribution autonome.
 * Chaque test doit pouvoir charger ses propres classes Dompdf et Options.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PharDompdfResourcesTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/dompdf-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        if (file_exists($this->directory . '/test.phar')) {
            \Phar::unlinkArchive($this->directory . '/test.phar');
        }
        (new Filesystem())->remove($this->directory);
    }

    #[Test]
    public function testRendersWithEmbeddedFontsFromArchive(): void
    {
        $this->loadDompdf(true);
        $pdf = (new PdfRenderer())->render('<html><body>Migration réussie</body></html>');

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertStringContainsString('DejaVuSans', $pdf);
    }

    #[Test]
    public function testReportsMissingStylesheet(): void
    {
        $this->loadDompdf(false);
        $this->expectException(PdfGenerationException::class);
        $this->expectExceptionMessage('lib/res/html.css');

        (new PdfRenderer())->render('<p>Test</p>');
    }

    private function loadDompdf(bool $withResources): void
    {
        $project = dirname(__DIR__, 4);
        $dist = $this->directory . '/dist';
        $archive = $this->directory . '/test.phar';
        $lib = '/vendor/dompdf/dompdf';
        $fs = new Filesystem();
        $fs->dumpFile($dist . '/bin/sylius-upgrade-analyzer', '<?php');
        foreach (['VERSION', 'src/Options.php', 'src/Dompdf.php'] as $file) {
            $fs->copy($project . $lib . '/' . $file, $dist . $lib . '/' . $file);
        }
        if ($withResources) {
            $fs->mirror($project . $lib . '/lib/fonts', $dist . $lib . '/lib/fonts');
            $fs->copy($project . $lib . '/lib/res/html.css', $dist . $lib . '/lib/res/html.css');
        }

        (new Process([PHP_BINARY, '-d', 'phar.readonly=0', $project . '/.github/scripts/build-phar.php', $dist, $archive]))->mustRun();

        require 'phar://' . $archive . $lib . '/src/Options.php';
        require 'phar://' . $archive . $lib . '/src/Dompdf.php';
    }
}
