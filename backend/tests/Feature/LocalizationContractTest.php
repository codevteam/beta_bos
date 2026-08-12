<?php

namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class LocalizationContractTest extends TestCase
{
    private const APPS = ['store-admin', 'platform-admin', 'storefront'];

    public function test_frontend_components_contain_no_hardcoded_persian_text(): void
    {
        $violations = $this->scanApps(function (string $path): bool {
            $content = (string) file_get_contents($path);

            return preg_match('/[\x{0600}-\x{06FF}]/u', $content) === 1;
        });

        $this->assertSame([], $violations, 'Hardcoded Persian text found outside i18n bundles: '.implode(', ', $violations));
    }

    public function test_i18n_bundles_have_matching_keys(): void
    {
        $appsRoot = dirname(__DIR__, 3).'/apps';

        foreach (self::APPS as $app) {
            $fa = $this->bundleKeys($appsRoot.'/'.$app.'/src/i18n/fa.ts');
            $en = $this->bundleKeys($appsRoot.'/'.$app.'/src/i18n/en.ts');

            $missingInEn = array_values(array_diff($fa, $en));
            $missingInFa = array_values(array_diff($en, $fa));

            $this->assertSame([], $missingInEn, $app.': keys in fa missing from en');
            $this->assertSame([], $missingInFa, $app.': keys in en missing from fa');
        }
    }

    /**
     * @param  callable(string): bool  $predicate
     * @return list<string>
     */
    private function scanApps(callable $predicate): array
    {
        $appsRoot = dirname(__DIR__, 3).'/apps';
        $violations = [];

        foreach (self::APPS as $app) {
            $src = $appsRoot.'/'.$app.'/src';

            if (! is_dir($src)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                if (! in_array($file->getExtension(), ['vue', 'ts'], true)) {
                    continue;
                }

                $path = str_replace('\\', '/', $file->getPathname());

                if (str_contains($path, '/i18n/')) {
                    continue;
                }

                if ($predicate($path)) {
                    $violations[] = str_replace($appsRoot.'/', '', $path);
                }
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function bundleKeys(string $file): array
    {
        $content = (string) file_get_contents($file);
        preg_match_all("/^\s*'([^']+)':/m", $content, $matches);

        return array_values(array_unique($matches[1]));
    }
}
