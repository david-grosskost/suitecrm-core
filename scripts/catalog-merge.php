<?php

// Merges the catalogue of extensions of a client project into the one of the
// image it starts from (suitecrm-core), at the client's image build:
//
//   FROM ghcr.io/david-grosskost/suitecrm-core:<version> AS core
//   … vendor stage: php extensions-catalog.php … /app/catalog (its extensions)
//   FROM core
//   COPY --from=vendor /app/catalog/ /tmp/client-catalog/
//   RUN php /usr/local/share/suitecrm/build/catalog-merge.php /tmp/client-catalog
//
// An extension of the client replaces the one of the core with the same slug
// (its package, manifest and demo data); the others of the core stay. An
// extension the core installs on a new instance stays so; the client adds
// its own (required in either). The client catalogue is removed afterwards.
//
// @usage php catalog-merge.php <client-catalogue> [<image-catalogue>]

declare(strict_types=1);

$client = rtrim((string) ($argv[1] ?? ''), '/');
$image = rtrim((string) ($argv[2] ?? '/usr/local/share/suitecrm/extensions'), '/');
if ($client === '' || !is_file("$client/index.json") || !is_file("$image/index.json")) {
    fwrite(STDERR, "usage : php catalog-merge.php <catalogue-client> [<catalogue-image>] (chacun avec index.json)\n");
    exit(2);
}

/**
 * Entries of an index.json, by slug.
 *
 * @return array<string, array<string, mixed>>
 */
function entries(string $catalog): array
{
    $data = json_decode((string) file_get_contents("$catalog/index.json"), true);
    $entries = [];
    foreach (is_array($data) ? $data : [] as $entry) {
        $slug = is_array($entry) ? ($entry['slug'] ?? null) : null;
        if (is_array($entry) && is_string($slug)) {
            /** @var array<string, mixed> $entry */
            $entries[$slug] = $entry;
        }
    }

    return $entries;
}

/**
 * Removes a directory and everything in it.
 */
function removeTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $item) {
        if ($item instanceof SplFileInfo) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
    }
    rmdir($dir);
}

$merged = entries($image);
foreach (entries($client) as $slug => $entry) {
    $previous = $merged[$slug] ?? null;
    if ($previous !== null) {
        // The core's version of this extension: its files go.
        foreach (['file', 'manifest'] as $key) {
            if (is_string($previous[$key] ?? null)) {
                @unlink("$image/{$previous[$key]}");
            }
        }
        removeTree("$image/seeders/$slug");
    }
    foreach (['file', 'manifest'] as $key) {
        $name = is_string($entry[$key] ?? null) ? basename($entry[$key]) : '';
        if ($name === '' || !copy("$client/$name", "$image/$name")) {
            fwrite(STDERR, "catalog-merge : $slug, fichier « $name » introuvable dans $client\n");
            exit(1);
        }
    }
    if (is_dir("$client/seeders/$slug")) {
        @mkdir("$image/seeders", 0o755, true);
        rename("$client/seeders/$slug", "$image/seeders/$slug");
    }
    $entry['required'] = ($entry['required'] ?? false) === true || ($previous['required'] ?? false) === true;
    $merged[$slug] = $entry;
    $version = is_string($entry['version'] ?? null) ? $entry['version'] : '?';
    $replaced = $previous !== null && is_string($previous['version'] ?? null) ? $previous['version'] : '?';
    printf("  Extension %s : %s%s\n", $slug, $version, $previous !== null ? " (remplace $replaced)" : '');
}

ksort($merged);
file_put_contents(
    "$image/index.json",
    json_encode(array_values($merged), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n",
);
removeTree($client);
echo '  Catalogue fusionné : ' . implode(', ', array_keys($merged)) . ".\n";
