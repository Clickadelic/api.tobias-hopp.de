import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';

function validateVersion(version) {
    if (!version || !/^[0-9][0-9A-Za-z.+_-]*$/.test(version)) {
        throw new Error(
            'Version must start with a digit and contain only letters, digits, dots, plus signs, underscores, or hyphens.',
        );
    }

    return version;
}

function readmeVersion() {
    const readme = readFileSync('README.md', 'utf8');
    const markers = [...readme.matchAll(/<!--\s*app-version:([\s\S]*?)\s*-->/g)];
    if (markers.length !== 1) {
        throw new Error('Expected exactly one app-version marker in README.md.');
    }

    return validateVersion(markers[0][1].trim());
}

function updateBadge(version) {
    const readme = readFileSync('README.md', 'utf8');
    const marker = /<!-- version-badge:start -->[\s\S]*?<!-- version-badge:end -->/g;
    if ([...readme.matchAll(marker)].length !== 1) {
        throw new Error('Expected exactly one version badge marker in README.md.');
    }

    const badgeVersion = encodeURIComponent(version.replaceAll('-', '--').replaceAll('_', '__'));
    const badge = `<!-- version-badge:start -->\n![Version](https://img.shields.io/badge/version-v${badgeVersion}-blue)\n<!-- version-badge:end -->`;
    writeFileSync('README.md', readme.replace(marker, () => badge));
}

const command = process.argv[2];

if (command === 'sync') {
    const version = readmeVersion();
    writeFileSync('VERSION', `${version}\n`);
    console.log(`Synced version ${version} to VERSION.`);
} else if (command === 'install-hook') {
    const hook = execFileSync('git', ['rev-parse', '--git-path', 'hooks/pre-commit'], {
        encoding: 'utf8',
    }).trim();
    writeFileSync(
        hook,
        '#!/bin/sh\nset -e\ncd "$(git rev-parse --show-toplevel)"\nnode scripts/version.mjs sync\nnode scripts/version.mjs badge\ngit add -- VERSION README.md\n',
        { flag: 'wx', mode: 0o755 },
    );
    console.log(`Installed pre-commit hook at ${hook}.`);
} else if (command === 'badge') {
    updateBadge(validateVersion(readFileSync('VERSION', 'utf8').trim()));
} else {
    throw new Error('Expected sync, install-hook, or badge.');
}
