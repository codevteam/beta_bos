<?php

namespace App\Console\Commands;

use NunoMaduro\Collision\Adapters\Laravel\Commands\TestCommand as CollisionTestCommand;

/**
 * Project-aware `artisan test` command.
 *
 * Per project decision D-010, all PHP invocations MUST run with the dedicated
 * project php.ini at `<repo-root>/.php/php.ini` (it enables the sodium, gd,
 * exif, intl, ... extensions that the default host PHP does not load).
 *
 * Collision's upstream `artisan test` builds the PHPUnit subprocess using a
 * bare `[PHP_BINARY, 'vendor/phpunit/phpunit/phpunit']` and never propagates the
 * `-c` flag that the parent `artisan` was started with. As a result the child
 * process runs with the host default ini (no sodium) and every Ed25519
 * integrity test fails with "Call to undefined function
 * sodium_crypto_sign_keypair()".
 *
 * We override only `binary()` to re-inject `-c <ini>` so the test subprocess
 * honours the same extension set as the rest of the project.
 */
class TestCommand extends CollisionTestCommand
{
    /**
     * Build the subprocess command, prepending the project php.ini via `-c`.
     *
     * @return array
     */
    protected function binary()
    {
        $binary = parent::binary();

        // parent() returns [PHP_BINARY, <phpunit|pest binary>, ...opts].
        // Inject `-c <ini>` immediately after the PHP executable.
        array_splice($binary, 1, 0, ['-c', $this->projectPhpIni()]);

        return $binary;
    }

    /**
     * Resolve the project php.ini path relative to the Laravel base path.
     *
     * The repository root is one level above the Laravel `backend/` directory,
     * where the canonical `.php/php.ini` lives (see D-010).
     */
    private function projectPhpIni(): string
    {
        $repoRoot = dirname(base_path());

        return $repoRoot.DIRECTORY_SEPARATOR.'.php'.DIRECTORY_SEPARATOR.'php.ini';
    }
}
