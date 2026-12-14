<?php
/**
 * download of the latest Font Awesome Free release (web package) from GitHub
 *
 * the addon does not ship Font Awesome anymore, the free package is loaded on demand
 * (install, package page, console) and imported like an uploaded zip
 */

class rex_fa_downloader
{
    /**
     * supported major version of free packages
     */
    public const MAJOR_VERSION = 7;

    /**
     * GitHub releases of Font Awesome
     */
    public const RELEASES_URL = 'https://api.github.com/repos/FortAwesome/Font-Awesome/releases?per_page=30';

    /**
     * cache lifetime of release info in seconds
     */
    private const CACHE_TTL = 6 * 3600;

    /**
     * max size of the zip (bytes)
     */
    private const MAX_SIZE = 100 * 1024 * 1024;

    /**
     * latest stable free release of the supported major version
     *
     * @param bool $useCache
     * @return array{version: string, file: string, url: string, size: int, published: string}
     * @throws Exception
     */
    public static function getLatestRelease(bool $useCache = true): array {
        $cacheFile = rex_path::addonCache(rex_fa_package::PACKAGE, 'latest-free-release.json');

        if($useCache) {
            $cached = rex_file::getCache($cacheFile, []);

            if(isset($cached['release'], $cached['checked']) && $cached['checked'] > time() - self::CACHE_TTL) {
                return $cached['release'];
            }
        }

        $socket = rex_socket::factoryUrl(self::RELEASES_URL);
        $socket->addHeader('Accept', 'application/vnd.github+json');
        $socket->setTimeout(8);
        $response = $socket->doGet();

        if(!$response->isOk()) {
            throw new Exception(sprintf(rex_i18n::rawMsg('fa_iconpicker_error_download_releases'), $response->getStatusCode()));
        }

        $releases = json_decode($response->getBody(), true);

        if(!is_array($releases)) {
            throw new Exception(sprintf(rex_i18n::rawMsg('fa_iconpicker_error_download_releases'), 'json'));
        }

        $latest = null;

        foreach($releases as $release) {
            if(!empty($release['draft']) || !empty($release['prerelease'])) {
                continue;
            }

            $version = ltrim((string)($release['tag_name'] ?? ''), 'v');

            if(!preg_match('@^'.self::MAJOR_VERSION.'\.\d+\.\d+$@', $version)) {
                continue;
            }

            if(!is_null($latest) && version_compare($version, $latest['version'], '<=')) {
                continue;
            }

            $file = 'fontawesome-free-'.$version.'-web.zip';

            foreach($release['assets'] ?? [] as $asset) {
                if(($asset['name'] ?? '') === $file && !empty($asset['browser_download_url'])) {
                    $latest = [
                        'version' => $version,
                        'file' => $file,
                        'url' => (string)$asset['browser_download_url'],
                        'size' => (int)($asset['size'] ?? 0),
                        'published' => (string)($release['published_at'] ?? ''),
                    ];
                    break;
                }
            }
        }

        if(is_null($latest)) {
            throw new Exception(sprintf(rex_i18n::rawMsg('fa_iconpicker_error_download_norelease'), self::MAJOR_VERSION));
        }

        rex_file::putCache($cacheFile, ['checked' => time(), 'release' => $latest]);

        return $latest;
    }

    /**
     * latest release, null if GitHub is not reachable
     *
     * @return array|null
     */
    public static function getLatestReleaseOrNull(): ?array {
        // remember failures for a while (server without internet access: no timeout on each page view)
        $failFile = rex_path::addonCache(rex_fa_package::PACKAGE, 'latest-free-release-failed.json');
        $failed = rex_file::getCache($failFile, []);

        if(isset($failed['checked']) && $failed['checked'] > time() - 3600) {
            return null;
        }

        try {
            $release = self::getLatestRelease();
            rex_file::delete($failFile);
            return $release;
        } catch (Throwable $e) {
            rex_file::putCache($failFile, ['checked' => time(), 'error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * is the release already installed (free package of same version)
     *
     * @param array $release
     * @return bool
     */
    public static function isInstalled(array $release): bool {
        return rex_fa_package::packageExists(new rex_fa_package('free', $release['version']));
    }

    /**
     * download zip of release into upload folder
     *
     * @param array|null $release null = latest release
     * @return string file name in upload folder (for rex_fa_importer::start())
     * @throws Exception
     */
    public static function download(?array $release = null): string {
        $release = $release ?? self::getLatestRelease(false);
        rex_fa_importer::raiseLimits();

        // only zips from the official GitHub releases
        if(!preg_match('@^https://github\.com/FortAwesome/Font-Awesome/releases/download/@', $release['url']) ||
           !preg_match('@^fontawesome-free-\d+\.\d+\.\d+-web\.zip$@', $release['file'])) {
            throw new Exception(sprintf(rex_i18n::rawMsg('fa_iconpicker_error_download_failed'), rex_escape($release['url'])));
        }

        $uploadFolder = rex_fa_importer::getUploadFolder();
        rex_dir::create($uploadFolder);

        if(!rex_dir::isWritable($uploadFolder)) {
            throw new Exception(rex_i18n::rawMsg('fa_iconpicker_error_upload_not_writable'));
        }

        $target = $uploadFolder.$release['file'];
        $tmp = $target.'.download';

        // GitHub redirects release assets to its storage host
        $socket = rex_socket::factoryUrl($release['url']);
        $socket->followRedirects(5);
        $socket->setTimeout(120);
        $response = $socket->doGet();

        if(!$response->isOk()) {
            throw new Exception(sprintf(rex_i18n::rawMsg('fa_iconpicker_error_download_failed'), rex_escape($release['url']).' (HTTP '.$response->getStatusCode().')'));
        }

        $body = $response->getBody();
        $size = strlen($body);

        if($size == 0 || $size > self::MAX_SIZE || ($release['size'] > 0 && $size != $release['size']) || !rex_file::put($tmp, $body)) {
            throw new Exception(sprintf(rex_i18n::rawMsg('fa_iconpicker_error_download_failed'), rex_escape($release['url'])));
        }

        unset($body);

        // valid zip archive (rex_fa_importer reads it with ZipArchive as well)
        $zip = new ZipArchive();

        if($zip->open($tmp) !== true) {
            rex_file::delete($tmp);
            throw new Exception(sprintf(rex_i18n::rawMsg('fa_iconpicker_error_download_failed'), rex_escape($release['url'])));
        }

        $zip->close();

        if(!rex_file::move($tmp, $target)) {
            rex_file::delete($tmp);
            throw new Exception(rex_i18n::rawMsg('fa_iconpicker_error_upload_not_writable'));
        }

        return $release['file'];
    }

    /**
     * download and import latest release synchronously (install, console)
     *
     * @param bool $activate activate the new package (otherwise only if no package is active yet)
     * @return array import state
     * @throws Exception
     */
    public static function downloadAndImport(bool $activate = false): array {
        $file = self::download();

        return rex_fa_importer::importSync($file, $activate);
    }
}
