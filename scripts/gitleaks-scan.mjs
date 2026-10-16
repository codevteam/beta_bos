import { existsSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const repoRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const gitleaksBin = process.env.GITLEAKS_BIN || 'gitleaks';
const configPath = resolve(repoRoot, '.gitleaks.toml');
const hasConfig = existsSync(configPath);
const sourcePath = process.argv[2] || repoRoot;

const runGitleaks = () => {
    const args = ['dir', '--no-banner', '--source', sourcePath];
    if (hasConfig) {
        args.push('--config', configPath);
    }

    const result = spawnSync(gitleaksBin, args, {
        cwd: repoRoot,
        encoding: 'utf8',
        stdio: 'pipe',
    });

    return result;
};

const fallbackScan = async () => {
    const mod = await import('./secret-scan.mjs');
    return mod.default?.() ?? undefined;
};

const main = async () => {
    const result = runGitleaks();

    if (result.status === 0) {
        process.stdout.write(result.stdout ?? '');
        return;
    }

    if (result.error && result.error.code === 'ENOENT') {
        await fallbackScan();
        return;
    }

    if (result.error) {
        throw result.error;
    }

    process.stderr.write(result.stderr ?? '');
    process.exit(result.status ?? 1);
};

await main();
