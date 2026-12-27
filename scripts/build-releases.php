<?php

declare(strict_types=1);

/**
 * Builds release ZIP archives for each billing module plus an all-in-one bundle.
 */
$root = realpath(__DIR__.'/..');
if ($root === false) {
    fwrite(STDERR, "Unable to resolve repository root.\n");
    exit(1);
}

if (! class_exists(ZipArchive::class)) {
    fwrite(STDERR, "PHP ZipArchive extension is required.\n");
    exit(1);
}

$version = trim((string) @file_get_contents($root.'/VERSION'));
if ($version === '' || ! preg_match('/^\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.-]+)?$/', $version)) {
    fwrite(STDERR, "Invalid or missing VERSION file.\n");
    exit(1);
}

$releaseDir = $root.'/release';
if (! is_dir($releaseDir) && ! mkdir($releaseDir, 0755, true) && ! is_dir($releaseDir)) {
    fwrite(STDERR, "Unable to create release directory: {$releaseDir}\n");
    exit(1);
}

$targets = [
    "proxmox-reseller-whmcs-{$version}.zip" => ['whmcs'],
    "proxmox-reseller-paymenter-{$version}.zip" => ['paymenter'],
    "proxmox-reseller-blesta-{$version}.zip" => ['blesta'],
    "proxmox-reseller-billing-modules-all-{$version}.zip" => ['whmcs', 'paymenter', 'blesta', 'docs', 'README.md', 'CHANGELOG.md', 'LICENSE', 'VERSION'],
];

$sums = [];
foreach ($targets as $archiveName => $entries) {
    $outPath = $releaseDir.'/'.$archiveName;
    if (is_file($outPath)) {
        unlink($outPath);
    }

    $zip = new ZipArchive;
    if ($zip->open($outPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fwrite(STDERR, "Failed to create archive: {$outPath}\n");
        exit(1);
    }

    $fileCount = 0;
    foreach ($entries as $entry) {
        $full = $root.'/'.$entry;
        if (is_file($full)) {
            $zip->addFile($full, $entry);
            $zip->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, (0100644 << 16));
            $fileCount++;
            continue;
        }
        if (! is_dir($full)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            /** @var SplFileInfo $file */
            if (! $file->isFile()) {
                continue;
            }
            $abs = str_replace('\\', '/', $file->getPathname());
            $rel = ltrim(substr($abs, strlen(str_replace('\\', '/', $root))), '/');
            if (str_ends_with($rel, '.DS_Store') || str_contains('/'.$rel, '/.git/')) {
                continue;
            }
            $zip->addFile($abs, $rel);
            $zip->setExternalAttributesName($rel, ZipArchive::OPSYS_UNIX, (0100644 << 16));
            $fileCount++;
        }
    }

    $zip->close();
    $hash = hash_file('sha256', $outPath);
    $sums[] = "{$hash}  {$archiveName}";
    fwrite(STDOUT, sprintf("Built %-54s (%2d files, %5.1f KB)\n", $archiveName, $fileCount, filesize($outPath) / 1024));
}

file_put_contents($releaseDir.'/SHA256SUMS.txt', implode("\n", $sums)."\n");
fwrite(STDOUT, "Wrote release/SHA256SUMS.txt\n");
