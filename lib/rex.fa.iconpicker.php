<?php
/**
 * @date     29.05.2020 12:28
 * @author   Peter Schulze [p.schulze@bitshifters.de]
 */

class rex_fa_iconpicker
{
    /**
     * @var string|null
     * free or pro
     */
    private static $activeVariant;

    /**
     * @var string|null
     * active version (for example 7.3.1)
     */
    private static $activeVersion;

    /**
     * @var string|null
     * active subset hash (sha1) [only filled if is subset / not full default package]
     */
    private static $activeSubset;

    /**
     * @var bool
     */
    private static $activeLoaded = false;

    /**
     * constants
     */
    public const ALL_MIN_CSS = 'all.min.css';

    /**
     * media manager types
     */
    public const MM_TYPE_CSS = 'font-awesome';
    public const MM_TYPE_FONTS = 'font-awesome-font-src';

    /**
     * for special/old versions
     */
    public const ALL_MIN_CSS_CUSTOMS = [
        '<5.3' => 'all.css'
    ];

    /**
     * sort order of families (unknown families are sorted alphabetically after these)
     */
    public const FAMILY_ORDER = ['classic', 'duotone', 'sharp', 'sharp-duotone', 'brands'];

    /**
     * sort order of styles (unknown styles are sorted alphabetically after these)
     */
    public const STYLE_ORDER = ['thin', 'light', 'regular', 'semibold', 'solid', 'brands'];

    /**
     * load active package from config
     */
    private static function loadActive(): void {
        if(self::$activeLoaded) {
            return;
        }

        $addon = rex_addon::get(rex_fa_package::PACKAGE);

        self::$activeVariant = $addon->getConfig("variant");
        self::$activeVersion = $addon->getConfig("version");
        self::$activeSubset = $addon->getConfig("subset");
        self::$activeSubset = (self::$activeSubset === "" ? null : self::$activeSubset);
        self::$activeLoaded = true;
    }

    /**
     * reset internal cache of active package (after activation of another package)
     */
    public static function resetActive(): void {
        self::$activeLoaded = false;
        self::$activeVariant = self::$activeVersion = self::$activeSubset = null;
    }

    /**
     * get active variant
     *
     * @return string|null
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public static function getActiveVariant(): ?string {
        self::loadActive();
        return self::$activeVariant;
    }

    /**
     * get active version
     *
     * @return string|null
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public static function getActiveVersion(): ?string {
        self::loadActive();
        return self::$activeVersion;
    }

    /**
     * get active subset
     *
     * @return string|null
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public static function getActiveSubset(): ?string {
        self::loadActive();
        return self::$activeSubset;
    }

    /**
     * get active package object
     *
     * @return rex_fa_package|null
     */
    public static function getActivePackage(): ?rex_fa_package {
        if(is_null(self::getActiveVariant()) || is_null(self::getActiveVersion())) {
            return null;
        }

        return new rex_fa_package(self::getActiveVariant(), self::getActiveVersion(), self::getActiveSubset());
    }

    /**
     * is an active package configured and still present?
     * (lenient: package folder or icons in db are sufficient, so a configured package is never replaced
     * automatically because of a temporary problem, e.g. during install/update)
     *
     * @return bool
     */
    public static function hasActivePackage(): bool {
        $active = self::getActivePackage();

        if(is_null($active)) {
            return false;
        }

        if(is_dir(rex_path::data(self::getPackageFolder($active->getVariant(), $active->getVersion(), $active->getSubset())))) {
            return true;
        }

        try {
            return $active->getIconCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * relative package folder (relative to data path)
     *
     * @param string|null $variant
     * @param string|null $version
     * @param string|null $subset
     * @return string
     */
    public static function getPackageFolder(?string $variant, ?string $version, ?string $subset = null): string {
        return rex_fa_package::PACKAGE_PATH.$variant.DIRECTORY_SEPARATOR."$variant-$version".(!is_null($subset) && $subset !== '' ? "-".$subset : "");
    }

    /**
     * get path to active package css file
     *
     * @param bool $startFromCMSRoot start from cms root instead of server root
     * @param bool $pathOnly
     * @return string|null
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public static function getCssPath(bool $startFromCMSRoot = false, bool $pathOnly = false): ?string {
        return self::getCssPathSpecific(self::getActiveVariant(), self::getActiveVersion(), self::getActiveSubset(), $startFromCMSRoot, $pathOnly);
    }

    /**
     * get path to provided package css file
     *
     * @param string|null $variant
     * @param string|null $version
     * @param string|null $subset
     * @param bool $startFromCMSRoot start from cms root instead of server root
     * @param bool $pathOnly
     * @return string|null
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public static function getCssPathSpecific(?string $variant, ?string $version, ?string $subset = null, bool $startFromCMSRoot = false, bool $pathOnly = false): ?string {
        if(is_null($variant) || is_null($version)) {
            return null;
        }

        $basePath = self::getPackageFolder($variant, $version, $subset);
        $file = (!$pathOnly ? self::getCSSVersionPath($variant, $version, $subset) : 'css'.DIRECTORY_SEPARATOR);

        if(is_null($file)) {
            return null;
        }

        $path = (!$startFromCMSRoot ?
                    rex_path::data($basePath.DIRECTORY_SEPARATOR.$file) :
                    "redaxo".DIRECTORY_SEPARATOR."data".DIRECTORY_SEPARATOR.$basePath.DIRECTORY_SEPARATOR.$file
                );

        return (file_exists($path) || $startFromCMSRoot ? $path : null);
    }

    /**
     * last part of CSS part, can differ depending on version
     *
     * @param string|null $variant
     * @param string|null $version
     * @param string|null $subset
     * @return string|null
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public static function getCSSVersionPath(?string $variant, ?string $version, ?string $subset = null): ?string {
        $fileName = self::getCssFileNameSpecific($variant, $version, $subset);

        return (is_null($fileName) ? null : 'css'.DIRECTORY_SEPARATOR.$fileName);
    }

    /**
     * file name of main css file for given package (all.min.css or older equivalents)
     *
     * @param string|null $variant
     * @param string|null $version
     * @param string|null $subset
     * @return string|null
     */
    public static function getCssFileNameSpecific(?string $variant, ?string $version, ?string $subset = null): ?string {
        if(is_null($variant) || is_null($version)) {
            return null;
        }

        $cssFolder = rex_path::data(self::getPackageFolder($variant, $version, $subset).DIRECTORY_SEPARATOR.'css'.DIRECTORY_SEPARATOR);

        if(file_exists($cssFolder.self::ALL_MIN_CSS)) {
            return self::ALL_MIN_CSS;
        }

        foreach(self::ALL_MIN_CSS_CUSTOMS as $versionCompare => $cssPath) {
            preg_match("@^([<>=]*)(\d+.*)@", $versionCompare, $matches);

            if(count($matches) == 3 && rex_version::compare($version, $matches[2], $matches[1]) && file_exists($cssFolder.$cssPath)) {
                return $cssPath;
            }
        }

        return null;
    }

    /**
     * get active css file name
     *
     * @return string|null
     * @author Peter Schulze | p.schulze[at]bitshifters.de
     */
    public static function getActiveCssFileName(): ?string {
        return self::getCssFileNameSpecific(self::getActiveVariant(), self::getActiveVersion(), self::getActiveSubset());
    }

    /**
     * base url for media manager requests WITHOUT domain
     *
     * @return string
     */
    public static function getBaseUrl(): string {
        if(rex::isBackend()) {
            return rex_url::frontend();
        }

        if(rex_addon::get("yrewrite")->isAvailable() && class_exists('rex_yrewrite') && rex_yrewrite::getCurrentDomain()) {
            return rex_yrewrite::getCurrentDomain()->getPath();
        }

        $path = parse_url(rex::getServer(), PHP_URL_PATH);

        return (is_string($path) && $path !== '' ? rtrim($path, '/').'/' : '/');
    }

    /**
     * media manager url (relative, without domain)
     *
     * @param string $type
     * @param string $file
     * @param bool $cacheBuster
     * @return string
     */
    public static function getMediaManagerUrl(string $type, string $file, bool $cacheBuster = true): string {
        $buster = '';

        if($cacheBuster) {
            // include modification time of css file, so re-processed css (re-import, reinstall) is not served from browser cache
            $cssFolder = ($type === self::MM_TYPE_CSS ? self::getCssPath(false, true) : null);
            $mtime = (!is_null($cssFolder) && is_file($cssFolder.$file) ? (string)filemtime($cssFolder.$file) : '');

            $buster = '&v='.substr(sha1(self::getActiveVariant().self::getActiveVersion().self::getActiveSubset().rex_addon::get(rex_fa_package::PACKAGE)->getVersion().$mtime), 0, 10);
        }

        return self::getBaseUrl().'index.php?rex_media_type='.rawurlencode($type).'&rex_media_file='.rawurlencode($file).$buster;
    }

    /**
     * get url for active package css file (via media manager, without domain)
     *
     * @return string|null
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public static function getCssUrl(): ?string {
        $fileName = self::getActiveCssFileName();

        if(is_null($fileName)) {
            return null;
        }

        return self::getMediaManagerUrl(self::MM_TYPE_CSS, $fileName);
    }

    /**
     * get url for scoped backend css of active package
     *
     * @return string|null
     */
    public static function getScopedCssUrl(): ?string {
        $cssFolder = self::getCssPath(false, true);

        if(is_null($cssFolder)) {
            return null;
        }

        // create scoped css on demand (packages imported with older addon versions)
        if(!file_exists($cssFolder.rex_fa_css::SCOPED_CSS) && !is_null(self::getActiveCssFileName())) {
            rex_fa_css::processPackage($cssFolder, self::getActiveCssFileName());
            self::clearMediaManagerCache();
        }

        if(!file_exists($cssFolder.rex_fa_css::SCOPED_CSS)) {
            return null;
        }

        return self::getMediaManagerUrl(self::MM_TYPE_CSS, rex_fa_css::SCOPED_CSS);
    }

    /**
     * get <link> tag for active package css (frontend)
     *
     * @param string $media
     * @return string
     */
    public static function getCssLinkTag(string $media = 'screen,print'): string {
        $url = self::getCssUrl();

        if(is_null($url)) {
            return '';
        }

        return '<link rel="stylesheet" href="'.rex_escape($url).'" type="text/css" media="'.rex_escape($media).'" />';
    }

    /**
     * url for provided package css file is no longer available directly (data folder is not public), use media manager
     *
     * @param string $variant
     * @param string $version
     * @param string|null $subset
     * @return string|null
     * @deprecated since 2.0, use getCssUrl() for the active package
     */
    public static function getCssUrlSpecific(string $variant, string $version, ?string $subset = null): ?string {
        return self::getCssUrl();
    }

    /**
     * css classes for a family/style combination, depending on package version
     *
     * @param string $family
     * @param string $style
     * @param string|null $version package version (defaults to active)
     * @return string
     */
    public static function getStyleClasses(string $family, string $style, ?string $version = null): string {
        $version = $version ?? (string)self::getActiveVersion();
        $major = (int)$version;

        // FA 5: short prefixes
        if($major > 0 && $major < 6) {
            if($family == 'brands' || $style == 'brands') {
                return 'fab';
            }

            if($family == 'duotone') {
                return 'fad';
            }

            return ['thin' => 'fat', 'light' => 'fal', 'regular' => 'far', 'solid' => 'fas'][$style] ?? 'fa';
        }

        if($family == 'brands' || $style == 'brands') {
            return 'fa-brands';
        }

        if($family == 'classic') {
            return 'fa-'.$style;
        }

        // FA 6.0 - 6.3: duotone solid is "fa-duotone" only
        if($family == 'duotone' && $style == 'solid' && $version !== '' && rex_version::compare($version, '6.4.0', '<')) {
            return 'fa-duotone';
        }

        return 'fa-'.$family.' fa-'.$style;
    }

    /**
     * human readable label of family
     *
     * @param string $family
     * @return string
     */
    public static function getFamilyLabel(string $family): string {
        $key = 'fa_iconpicker_family_'.str_replace('-', '_', $family);

        return rex_i18n::hasMsg($key) ? rex_i18n::msg($key) : ucwords(str_replace('-', ' ', $family));
    }

    /**
     * human readable label of style
     *
     * @param string $style
     * @return string
     */
    public static function getStyleLabel(string $style): string {
        $key = 'fa_iconpicker_style_'.str_replace('-', '_', $style);

        return rex_i18n::hasMsg($key) ? rex_i18n::msg($key) : ucwords(str_replace('-', ' ', $style));
    }

    /**
     * short code of style for compact selectors (T, L, R, SB, S, B ...)
     *
     * @param string $style
     * @return string
     */
    public static function getStyleShortCode(string $style): string {
        $codes = ['thin' => 'T', 'light' => 'L', 'regular' => 'R', 'semibold' => 'SB', 'solid' => 'S', 'brands' => 'B'];

        return $codes[$style] ?? strtoupper(substr($style, 0, 2));
    }

    /**
     * position for sorting
     *
     * @param string $value
     * @param array $order
     * @return string
     */
    private static function sortKey(string $value, array $order): string {
        $pos = array_search($value, $order, true);

        return ($pos === false ? '9'.$value : '0'.str_pad((string)$pos, 3, '0', STR_PAD_LEFT));
    }

    /**
     * sort list of styles (each ['family' => ..., 'style' => ...])
     *
     * @param array $styles
     * @return array
     */
    public static function sortStyles(array $styles): array {
        usort($styles, static function($a, $b) {
            return strcmp(
                self::sortKey($a['family'], self::FAMILY_ORDER).'|'.self::sortKey($a['style'], self::STYLE_ORDER),
                self::sortKey($b['family'], self::FAMILY_ORDER).'|'.self::sortKey($b['style'], self::STYLE_ORDER)
            );
        });

        return $styles;
    }

    /**
     * sort list of family names
     *
     * @param array $families
     * @return array
     */
    public static function sortFamilies(array $families): array {
        usort($families, static fn($a, $b) => strcmp(self::sortKey($a, self::FAMILY_ORDER), self::sortKey($b, self::FAMILY_ORDER)));
        return $families;
    }

    /**
     * check value against filter list (comma separated, "*" = all, wildcards allowed)
     *
     * @param string $value
     * @param string|array|null $filter
     * @return bool
     */
    public static function matchesFilter(string $value, $filter): bool {
        if(is_null($filter)) {
            return true;
        }

        if(!is_array($filter)) {
            $filter = preg_split('/[\s,]+/', trim((string)$filter), -1, PREG_SPLIT_NO_EMPTY);
        }

        if(count($filter) == 0) {
            return true;
        }

        foreach($filter as $pattern) {
            $pattern = strtolower(trim($pattern));

            if($pattern == '*' || $pattern == $value) {
                return true;
            }

            if(strpos($pattern, '*') !== false && preg_match('@^'.str_replace('\*', '.*', preg_quote($pattern, '@')).'$@', $value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * all class tokens which can be part of a stored value as style classes (for stripping)
     *
     * @return array
     */
    public static function getStyleClassTokens(): array {
        $tokens = ['fa', 'fat', 'fal', 'far', 'fas', 'fad', 'fab', 'fa-classic', 'fa-brands', 'fa-duotone', 'fa-sharp', 'fa-sharp-duotone'];

        foreach(self::STYLE_ORDER as $style) {
            $tokens[] = 'fa-'.$style;
        }

        $package = self::getActivePackage();

        if(!is_null($package)) {
            foreach($package->getStyles() as $style) {
                foreach(explode(' ', self::getStyleClasses($style['family'], $style['style'], $package->getVersion())) as $token) {
                    $tokens[] = $token;
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * get packages
     *
     * @param string|null $type
     * @return rex_fa_package[]
     * @throws rex_sql_exception
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public static function getPackages(?string $type = null): array {
        $where = '';
        $params = [];

        if($type != null) {
            $where = 'WHERE variant = :variant';
            $params[':variant'] = $type;
        }

        $packagesRaw = rex_sql::factory()->getArray("
            SELECT
                version,
                variant,
                subset
            FROM
                ".rex::getTable('fa_icons')."
            $where
            GROUP BY
                version,
                variant,
                subset
        ", $params);

        usort($packagesRaw, static function($a, $b) {
            if($a['variant'] != $b['variant']) {
                return ($a['variant'] == 'pro' ? -1 : 1);
            }

            $compare = version_compare($b['version'], $a['version']);

            return ($compare != 0 ? $compare : strcmp((string)$a['subset'], (string)$b['subset']));
        });

        $packages = [];

        foreach($packagesRaw as $pack) {
            $packages[] = new rex_fa_package($pack['variant'], $pack['version'], $pack['subset']);
        }

        return $packages;
    }

    /**
     * clear media manager cache for package css and font files
     */
    public static function clearMediaManagerCache(): void {
        if(rex_addon::get('media_manager')->isAvailable()) {
            rex_media_manager::deleteCache(null, self::MM_TYPE_CSS);
            rex_media_manager::deleteCache(null, self::MM_TYPE_FONTS);
        }
    }

    /**
     * fixing src:url() paths for given package and (re)create scoped backend css
     *
     * @param string|null $variant
     * @param string|null $version
     * @param string|null $subset
     * @return bool
     * @author Peter Schulze | p.schulze[at]bitshifters.de
     */
    public static function fixFontSrcInCss(?string $variant, ?string $version, ?string $subset = null): bool {
        $cssFolder = self::getCssPathSpecific($variant, $version, $subset, false, true);
        $cssFile = self::getCssFileNameSpecific($variant, $version, $subset);

        if(is_null($cssFolder) || is_null($cssFile)) {
            return false;
        }

        return rex_fa_css::processPackage($cssFolder, $cssFile);
    }

    /**
     * fixing src:url() paths in active package
     *
     * @return bool
     * @author Peter Schulze | p.schulze[at]bitshifters.de
     */
    public static function fixFontSrcInActiveCss(): bool {
        return self::fixFontSrcInCss(self::getActiveVariant(), self::getActiveVersion(), self::getActiveSubset());
    }
}
