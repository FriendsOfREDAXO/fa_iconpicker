<?php
/**
 * @date     02.06.2020 13:40
 * @author   Peter Schulze [p.schulze@bitshifters.de]
 */

class rex_fa_package
{
    /**
     * constants
     */
    public const PACKAGE = 'fa_iconpicker';
    public const PACKAGE_PATH = 'addons'.DIRECTORY_SEPARATOR.self::PACKAGE.DIRECTORY_SEPARATOR.'packages'.DIRECTORY_SEPARATOR;

    /**
     * legacy weight letters (addon < 2.0) mapped to family/style
     */
    public const LEGACY_WEIGHTS = [
        'T' => ['family' => 'classic', 'style' => 'thin'],
        'L' => ['family' => 'classic', 'style' => 'light'],
        'R' => ['family' => 'classic', 'style' => 'regular'],
        'S' => ['family' => 'classic', 'style' => 'solid'],
        'D' => ['family' => 'duotone', 'style' => 'solid'],
        'B' => ['family' => 'brands', 'style' => 'brands'],
    ];

    /**
     * @var string
     */
    private $variant;

    /**
     * @var string
     */
    private $version;

    /**
     * @var string|null
     */
    private $subset;

    /**
     * @var array|null
     */
    private $styles;

    /**
     * @var int|null
     */
    private $iconCount;

    /**
     * @var array|null
     */
    private $icons;

    /**
     * rex_fa_package constructor
     *
     * @param string|null $variant
     * @param string|null $version
     * @param string|null $subset
     */
    public function __construct(?string $variant, ?string $version, ?string $subset = null) {
        $this->variant = $variant ?? (string)rex_fa_iconpicker::getActiveVariant();
        $this->version = $version ?? (string)rex_fa_iconpicker::getActiveVersion();
        $this->subset = ($subset === '' ? null : $subset);
    }

    /**
     * import zip file(s) from upload folder synchronously (if $file is null, all not yet installed zips are imported)
     *
     * @param string|null $file
     * @param bool $stopOnErrors
     * @return array errors
     * @throws Exception
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public static function import(?string $file = null, bool $stopOnErrors = true): array {
        $errors = [];
        $files = ($file !== null ? [$file] : rex_fa_importer::getUploadedZips());

        foreach($files as $zip) {
            try {
                rex_fa_importer::importSync($zip, $file !== null);
            } catch (Exception $e) {
                if($stopOnErrors) {
                    throw $e;
                }

                $errors[] = $e->getMessage();
            }
        }

        return $errors;
    }

    /**
     * SQL condition and params for this package
     *
     * @param string $alias
     * @return array [string $where, array $params]
     */
    public function getWhere(string $alias = ''): array {
        $prefix = ($alias !== '' ? $alias.'.' : '');
        $params = [
            ':variant' => $this->variant,
            ':version' => $this->version,
        ];

        if(!is_null($this->subset)) {
            $params[':subset'] = $this->subset;
        }

        return [
            "{$prefix}variant = :variant AND {$prefix}version = :version AND {$prefix}subset ".(is_null($this->subset) ? 'IS NULL' : '= :subset'),
            $params
        ];
    }

    /**
     * @return string
     */
    public function getVariant(): string {
        return $this->variant;
    }

    /**
     * @return string
     */
    public function getVersion(): string {
        return $this->version;
    }

    /**
     * @return string|null
     */
    public function getSubset(): ?string {
        return $this->subset;
    }

    /**
     * identifier of package (folder and zip name)
     *
     * @return string
     */
    public function getName(): string {
        return $this->variant.'-'.$this->version.(!is_null($this->subset) ? '-'.$this->subset : '');
    }

    /**
     * available family/style combinations of package (sorted)
     *
     * @return array list of ['family' => string, 'style' => string]
     * @throws rex_sql_exception
     */
    public function getStyles(): array {
        if(is_null($this->styles)) {
            [$where, $params] = $this->getWhere();

            $rows = rex_sql::factory()->getArray("
                SELECT DISTINCT family, style
                FROM ".rex::getTable('fa_icons')."
                WHERE $where
            ", $params);

            $this->styles = rex_fa_iconpicker::sortStyles(array_map(static fn($row) => ['family' => (string)$row['family'], 'style' => (string)$row['style']], $rows));
        }

        return $this->styles;
    }

    /**
     * families of package (sorted)
     *
     * @return array
     */
    public function getFamilies(): array {
        return array_values(array_unique(array_column($this->getStyles(), 'family')));
    }

    /**
     * styles grouped by family: ['classic' => ['thin', 'solid'], ...]
     *
     * @return array
     */
    public function getStylesByFamily(): array {
        $result = [];

        foreach($this->getStyles() as $style) {
            $result[$style['family']][] = $style['style'];
        }

        return $result;
    }

    /**
     * legacy: list of weight labels
     *
     * @return array
     * @deprecated since 2.0, use getStyles()
     */
    public function getWeights(): array {
        return array_map(
            static fn($style) => rex_fa_iconpicker::getFamilyLabel($style['family']).' '.rex_fa_iconpicker::getStyleLabel($style['style']),
            $this->getStyles()
        );
    }

    /**
     * number of distinct icons (names) in package
     *
     * @return int
     * @throws rex_sql_exception
     */
    public function getIconCount(): int {
        if(is_null($this->iconCount)) {
            [$where, $params] = $this->getWhere();

            $count = rex_sql::factory()->getArray("
                SELECT COUNT(DISTINCT `name`) AS cnt
                FROM ".rex::getTable('fa_icons')."
                WHERE $where
            ", $params);

            $this->iconCount = (int)($count[0]['cnt'] ?? 0);
        }

        return $this->iconCount;
    }

    /**
     * check if package exists (file and db / has icons)
     *
     * @param rex_fa_package|null $package
     * @return bool
     * @author Peter Schulze | p.schulze[at]bitshifters.de
     */
    public static function packageExists(?rex_fa_package $package): bool {
        if(is_null($package)) {
            return false;
        }

        $css = rex_fa_iconpicker::getCssPathSpecific($package->getVariant(), $package->getVersion(), $package->getSubset());

        return !is_null($css) && file_exists($css) && $package->getIconCount() > 0;
    }

    /**
     * all icons of package (heavy for large pro packages, avoid in lists!)
     *
     * @return array name => stdClass (with ->styles list of "family/style")
     * @throws rex_sql_exception
     */
    public function getIcons(): array {
        if(is_null($this->icons)) {
            [$where, $params] = $this->getWhere();
            $this->icons = [];

            $rows = rex_sql::factory()->getArray("
                SELECT id, `name`, code, label, searchterms, family, style
                FROM ".rex::getTable('fa_icons')."
                WHERE $where
                ORDER BY `name` ASC
            ", $params);

            foreach($rows as $row) {
                if(!isset($this->icons[$row['name']])) {
                    $icon = new stdClass();
                    $icon->id = (int)$row['id'];
                    $icon->name = $row['name'];
                    $icon->code = $row['code'];
                    $icon->label = $row['label'];
                    $icon->searchterms = $row['searchterms'];
                    $icon->styles = [];

                    $this->icons[$row['name']] = $icon;
                }

                $this->icons[$row['name']]->styles[] = $row['family'].'/'.$row['style'];
            }
        }

        return $this->icons;
    }

    /**
     * @param string $iconName
     * @return stdClass|null
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public function getIcon(string $iconName): ?stdClass {
        $icons = $this->getIcons();
        return $icons[$iconName] ?? null;
    }

    /**
     * @return bool
     */
    public function isInstalled(): bool {
        return $this->getIconCount() > 0;
    }

    /**
     * is this package the active one?
     *
     * @return bool
     */
    public function isActive(): bool {
        return rex_fa_iconpicker::getActiveVariant() === $this->variant &&
               rex_fa_iconpicker::getActiveVersion() === $this->version &&
               rex_fa_iconpicker::getActiveSubset() === $this->subset;
    }

    /**
     * set active package
     *
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public function setActive(): void {
        $addon = rex_addon::get(self::PACKAGE);
        $addon->setConfig("variant", $this->getVariant());
        $addon->setConfig("version", $this->getVersion());
        $addon->setConfig("subset", $this->getSubset());

        rex_fa_iconpicker::resetActive();

        // ensure css is up to date (relative font urls, scoped backend css)
        rex_fa_iconpicker::fixFontSrcInCss($this->getVariant(), $this->getVersion(), $this->getSubset());
        rex_fa_iconpicker::clearMediaManagerCache();
    }

    /**
     * delete package (files and DB)
     *
     * @author Peter Schulze | p.schulze[at]bitshifters.de
     */
    public function delete(): void {
        rex_file::delete(rex_path::data(self::PACKAGE_PATH."uploads".DIRECTORY_SEPARATOR.$this->getName().".zip"));
        rex_dir::delete(rex_path::data(rex_fa_iconpicker::getPackageFolder($this->variant, $this->version, $this->subset)));

        [$where, $params] = $this->getWhere();
        rex_sql::factory()->setQuery("DELETE FROM ".rex::getTable('fa_icons')." WHERE $where", $params);

        $this->iconCount = 0;
        $this->styles = [];
        $this->icons = [];
    }

    /**
     * get latest package (pro first, then highest version)
     *
     * @return rex_fa_package|null
     * @throws rex_sql_exception
     * @author Peter Schulze [p.schulze@bitshifters.de]
     */
    public static function getLatestPackage(): ?rex_fa_package {
        $packages = rex_fa_iconpicker::getPackages();

        return $packages[0] ?? null;
    }
}
