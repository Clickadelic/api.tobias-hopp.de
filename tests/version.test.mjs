import { execFileSync } from 'node:child_process';
import { copyFileSync, mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const script = resolve('scripts/version.mjs');

function run(directory, command) {
    return execFileSync(process.execPath, [script, command], {
        cwd: directory,
        encoding: 'utf8',
        stdio: 'pipe',
    });
}

test('syncs the README version and updates its badge', () => {
    const directory = mkdtempSync(join(tmpdir(), 'api-version-'));
    try {
        writeFileSync(
            join(directory, 'README.md'),
            '<!-- app-version: 2.3.4-beta.1 -->\n<!-- version-badge:start -->\n![Version](https://img.shields.io/badge/version-v1.0.0-blue)\n<!-- version-badge:end -->\n',
        );
        run(directory, 'sync');
        assert.equal(readFileSync(join(directory, 'VERSION'), 'utf8'), '2.3.4-beta.1\n');

        run(directory, 'badge');
        const readme = readFileSync(join(directory, 'README.md'), 'utf8');
        assert.match(readme, /app-version: 2\.3\.4-beta\.1/);
        assert.match(readme, /version-v2\.3\.4--beta\.1-blue/);
    } finally {
        rmSync(directory, { recursive: true, force: true });
    }
});

test('rejects missing and invalid README versions', () => {
    const directory = mkdtempSync(join(tmpdir(), 'api-version-'));
    try {
        writeFileSync(join(directory, 'README.md'), '<!-- version-badge:start --><!-- version-badge:end -->');
        assert.throws(() => run(directory, 'sync'));

        writeFileSync(join(directory, 'README.md'), '<!-- app-version: bad version -->');
        assert.throws(() => run(directory, 'sync'));
    } finally {
        rmSync(directory, { recursive: true, force: true });
    }
});

test('pre-commit hook stages VERSION and the generated badge without staging .env', () => {
    const directory = mkdtempSync(join(tmpdir(), 'api-version-hook-'));
    const git = (...args) =>
        execFileSync('git', args, { cwd: directory, encoding: 'utf8', stdio: 'pipe' });
    try {
        git('init', '--quiet');
        git('config', 'user.name', 'Version Test');
        git('config', 'user.email', 'version-test@example.com');
        mkdirSync(join(directory, 'scripts'));
        copyFileSync(script, join(directory, 'scripts', 'version.mjs'));
        writeFileSync(
            join(directory, 'README.md'),
            '<!-- app-version: 1.0.0 -->\n<!-- version-badge:start -->\n<!-- version-badge:end -->\n',
        );
        writeFileSync(join(directory, '.env'), 'APP_VERSION=9.9.9\nAPP_KEY=private\n');

        run(directory, 'install-hook');
        assert.throws(() => run(directory, 'install-hook'));
        git('add', 'README.md');
        git('commit', '--quiet', '-m', 'Initial version');

        writeFileSync(
            join(directory, 'README.md'),
            '<!-- app-version: 2.0.0 -->\n<!-- version-badge:start -->\n<!-- version-badge:end -->\n',
        );
        git('add', 'README.md');
        git('commit', '--quiet', '-m', 'Bump version');

        assert.equal(git('show', 'HEAD:VERSION'), '2.0.0\n');
        assert.match(git('show', 'HEAD:README.md'), /version-v2\.0\.0-blue/);
        assert.doesNotMatch(git('ls-tree', '-r', '--name-only', 'HEAD'), /^\.env$/m);
    } finally {
        rmSync(directory, { recursive: true, force: true });
    }
});
