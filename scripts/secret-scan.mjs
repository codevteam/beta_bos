import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const tracked = execFileSync('git', ['ls-files', '-z'], { encoding: 'utf8' })
    .split('\0')
    .filter(Boolean)
    .filter((file) => !file.startsWith('vendor/') && !file.startsWith('node_modules/'));
const patterns = [
    /-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----/,
    /AWS_SECRET_ACCESS_KEY[ \t]*=[ \t]*[^\s#]+/,
    /MEDIA_BRIDGE_SECRET[ \t]*[:=][ \t]*[^<\s?$][^\s]*/,
];
const allowed = ['<from-secret-store>', 'from-secret-store', 'change-me-local-only', 'local-store1-bridge-secret-32-chars', 'replace-from-secret-store', 'local-drill-secret'];

for (const file of tracked) {
    let content;
    try {
        content = readFileSync(file, 'utf8');
    } catch {
        continue;
    }
    for (const pattern of patterns) {
        const match = content.match(pattern);
        if (match && !allowed.some((value) => match[0].includes(value))) {
            assert.fail(`possible secret in tracked file ${file}`);
        }
    }
}

console.log(`Secret scan passed for ${tracked.length} tracked files.`);
