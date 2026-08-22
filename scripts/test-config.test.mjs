// Focused validation of the Beta BOS backend test configuration policy.
//
// Proves:
//   1. The official test config (phpunit.pgsql.xml) targets PostgreSQL.
//   2. The test database is exactly `beta_bos_test`.
//   3. `beta_bos` (dev/prod) and production env are never the test target.
//   4. CI / default config does NOT silently fall back to SQLite.
//
// Run: node --test scripts/test-config.test.mjs

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const here = dirname(fileURLToPath(import.meta.url));
const backend = join(here, '..', 'backend');

function readConfig(name) {
  const raw = readFileSync(join(backend, name), 'utf8');
  const envs = {};
  const re = /<env\s+name="([^"]+)"\s+value="([^"]*)"/g;
  let m;
  while ((m = re.exec(raw)) !== null) {
    envs[m[1]] = m[2];
  }
  return { raw, envs };
}

const pgsql = readConfig('phpunit.pgsql.xml');
const defaultCfg = readConfig('phpunit.xml');

test('official config selects PostgreSQL', () => {
  assert.equal(pgsql.envs.DB_CONNECTION, 'pgsql',
    'phpunit.pgsql.xml must use DB_CONNECTION=pgsql');
  assert.equal(defaultCfg.envs.DB_CONNECTION, 'pgsql',
    'default phpunit.xml must use DB_CONNECTION=pgsql (no SQLite fallback)');
});

test('test database is exactly beta_bos_test', () => {
  assert.equal(pgsql.envs.DB_DATABASE, 'beta_bos_test',
    'phpunit.pgsql.xml must target DB_DATABASE=beta_bos_test');
  assert.equal(defaultCfg.envs.DB_DATABASE, 'beta_bos_test',
    'default phpunit.xml must target DB_DATABASE=beta_bos_test');
});

test('APP_ENV is testing', () => {
  assert.equal(pgsql.envs.APP_ENV, 'testing');
  assert.equal(defaultCfg.envs.APP_ENV, 'testing');
});

test('production and beta_bos are rejected as test targets', () => {
  for (const [file, cfg] of [['phpunit.pgsql.xml', pgsql], ['phpunit.xml', defaultCfg]]) {
    assert.notEqual(cfg.envs.DB_DATABASE, 'beta_bos',
      `${file} must not target the dev/prod database beta_bos`);
    assert.notEqual(cfg.envs.APP_ENV, 'production',
      `${file} must not use APP_ENV=production`);
  }
});

test('CI does not silently fall back to SQLite', () => {
  for (const [file, cfg] of [['phpunit.pgsql.xml', pgsql], ['phpunit.xml', defaultCfg]]) {
    assert.notEqual(cfg.envs.DB_CONNECTION, 'sqlite',
      `${file} must not force SQLite`);
    assert.ok(!/DB_DATABASE["'\s:=]*:memory:/i.test(cfg.raw),
      `${file} must not use an in-memory SQLite database`);
    assert.ok(!/:memory:/.test(cfg.raw),
      `${file} must not reference an in-memory database`);
  }
});
