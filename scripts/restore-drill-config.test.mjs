import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (file) => readFileSync(new URL(`../${file}`, import.meta.url), 'utf8');

test('restore drill is an isolated core and media stack', () => {
    const compose = read('docker-compose.restore-drill.yml');

    for (const required of [
        'name: beta-bos-drill',
        'postgres:',
        'redis:',
        'media-storage:',
        'postgres-tools:',
        'restore_drill_postgres:',
        'restore_drill_redis:',
        'restore_drill_media:',
        'TARGET_ENV: restore-drill',
    ]) {
        assert.match(compose, new RegExp(required.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')));
    }

    assert.doesNotMatch(compose, /core_postgres_data|core_redis_data|store1_media_data/);
    assert.doesNotMatch(compose, /^\s+ports:/m);
});

test('drill runner uses official scripts and verifies distinct tenant fixtures', () => {
    const runner = read('scripts/run-restore-drill.sh');

    for (const required of [
        'TARGET_ENV must be restore-drill',
        'backup-postgres.sh',
        'backup-redis.sh',
        'backup-media.sh',
        'restore-postgres.sh',
        'restore-redis.sh',
        'restore-media.sh',
        'tenant-alpha',
        'tenant-bravo',
        'tenant_isolation=passed',
    ]) {
        assert.ok(runner.includes(required), `missing ${required}`);
    }
});

test('media restore preserves a Docker volume mountpoint', () => {
    const restoreMedia = read('scripts/restore-media.sh');

    assert.match(restoreMedia, /CURRENT_MEDIA_ENTRIES=/);
    assert.match(restoreMedia, /mv -- "\$\{CURRENT_MEDIA_ENTRIES\[@\]\}"/);
    assert.doesNotMatch(restoreMedia, /mv "\$\{MEDIA_TARGET_DIR\}" "\$\{MEDIA_TARGET_DIR\}\.bak/);
});
