<?php
/**
 * step-wise import of Font Awesome web packages (zip)
 *
 * 1. start():  analyse zip, detect variant/version/subset/families/styles, extract needed folders, prepare icon chunks
 * 2. step():   insert next chunk of icons into database (repeat until done)
 * 3. finish(): process css (relative font urls, scoped backend css), activate package if appropriate, cleanup
 *
 * the backend calls these steps via rex_api_fa_iconpicker_packages to show progress, install/update use importSync()
 *
 * @author   Peter Schulze [p.schulze@bitshifters.de]
 */

class rex_fa_importer
{
    /**
     * icons (rows) per step
     */
    public const BATCH_SIZE = 2000;

    /**
     * rows per INSERT statement
     */
    public const INSERT_SIZE = 250;

    /**
     * folders which are always extracted
     */
    public const REQUIRED_FOLDERS = ['css', 'webfonts'];

    /**
     * optional folders => config key in package.yml
     */
    public const OPTIONAL_FOLDERS = [
        'svgs' => 'keep-svgs',
        'sprites' => 'keep-sprites',
        'js' => 'keep-js',
        'js-packages' => 'keep-js-packages',
        'less' => 'keep-less',
        'scss' => 'keep-scss',
        'otfs' => 'keep-otfs',
    ];

    /**
     * absolute path of upload folder
     *
     * @return string
     */
    public static function getUploadFolder(): string {
        return rex_path::data(rex_fa_package::PACKAGE_PATH.'uploads'.DIRECTORY_SEPARATOR);
    }

    /**
     * absolute path of job folder
     *
     * @param string|null $jobId
     * @return string
     */
    public static function getJobFolder(?string $jobId = null): string {
        return rex_path::addonData(rex_fa_package::PACKAGE, 'jobs'.DIRECTORY_SEPARATOR.(!is_null($jobId) ? $jobId.DIRECTORY_SEPARATOR : ''));
    }

    /**
     * raise php limits for long running imports (as far as allowed by server)
     */
    public static function raiseLimits(): void {
        if(function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        @ignore_user_abort(true);

        $current = self::iniBytes((string)ini_get('memory_limit'));

        if($current > 0 && $current < 1024 * 1024 * 1024) {
            @ini_set('memory_limit', '1024M');
        }
    }

    /**
     * convert php ini size to bytes (-1 = unlimited)
     *
     * @param string $value
     * @return int
     */
    public static function iniBytes(string $value): int {
        $value = trim($value);

        if($value === '' || $value === '-1') {
            return -1;
        }

        $number = (float)$value;

        switch(strtolower(substr($value, -1))) {
            case 'g': $number *= 1024;
            // no break
            case 'm': $number *= 1024;
            // no break
            case 'k': $number *= 1024;
        }

        return (int)$number;
    }

    /**
     * zip files in upload folder which are not installed yet
     *
     * @return array
     */
    public static function getUploadedZips(): array {
        $folder = self::getUploadFolder();
        $zips = [];

        if(!is_dir($folder)) {
            return $zips;
        }

        foreach(scandir($folder) as $file) {
            if($file[0] == '.' || !preg_match('@\.zip$@i', $file) || !is_file($folder.$file)) {
                continue;
            }

            // already converted and installed?
            if(preg_match('@^(?P<variant>free|pro)-(?P<version>[0-9\.]+)(?:-(?P<subset>[a-f0-9]{40}))?\.zip$@', $file, $m)) {
                $package = new rex_fa_package($m['variant'], $m['version'], $m['subset'] ?? null);

                if(rex_fa_package::packageExists($package)) {
                    continue;
                }
            }

            $zips[] = $file;
        }

        return $zips;
    }

    /**
     * import complete package in one request
     *
     * @param string $file zip file name in upload folder
     * @param bool $activate force activation
     * @return array final state
     * @throws Exception
     */
    public static function importSync(string $file, bool $activate = false): array {
        $state = self::start($file);

        while($state['status'] == 'importing') {
            $state = self::step($state['id']);
        }

        return self::finish($state['id'], $activate);
    }

    /**
     * step 1: analyse and prepare package
     *
     * @param string $file zip file name in upload folder
     * @return array state
     * @throws Exception
     */
    public static function start(string $file): array {
        self::raiseLimits();
        self::cleanupJobs();

        $uploadFolder = self::getUploadFolder();
        $file = rex_path::basename($file);
        $zipPath = $uploadFolder.$file;

        if(!is_dir($uploadFolder)) {
            throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_upload_not_existing"), $uploadFolder));
        }

        if(!is_writable($uploadFolder)) {
            throw new Exception(rex_i18n::rawMsg("fa_iconpicker_error_upload_not_writable"));
        }

        if(!preg_match('@\.zip$@i', $file) || !is_file($zipPath)) {
            throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_import_unzip"), $file));
        }

        $zip = new ZipArchive();

        if($zip->open($zipPath) !== true) {
            throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_import_unzip"), $file));
        }

        $log = [];

        try {
            // index entries, detect root folder by location of css/all(.min).css
            // (kits only contain the selected styles: css/fontawesome(.min).css + style files, no all.css)
            $entries = [];
            $root = null;
            $kitRoot = null;

            for($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);

                if($name === '' || strpos($name, '..') !== false || $name[0] == '/' || strpos($name, '__MACOSX') === 0) {
                    continue;
                }

                $entries[] = $name;

                if(preg_match('@^(.*?)css/all(?:\.min)?\.css$@', $name, $m) && (is_null($root) || strlen($m[1]) < strlen($root))) {
                    $root = $m[1];
                }

                if(preg_match('@^(.*?)css/fontawesome(?:\.min)?\.css$@', $name, $m) && (is_null($kitRoot) || strlen($m[1]) < strlen($kitRoot))) {
                    $kitRoot = $m[1];
                }
            }

            // no all.css: kit (or custom build), main css is created from fontawesome.css + style files after extraction
            $hasAllCss = !is_null($root);
            $root = $root ?? $kitRoot;

            if(is_null($root)) {
                $isDesktop = count(array_filter($entries, static fn($e) => preg_match('@(^|/)otfs/@', $e))) > 0;
                $zip->close();
                rex_file::delete($zipPath);

                throw new Exception(sprintf(rex_i18n::rawMsg($isDesktop ? "fa_iconpicker_error_import_desktop" : "fa_iconpicker_error_import_unknown_structure"), $file));
            }

            // detect variant and version from css header
            $cssHeader = '';

            foreach(['all.css', 'all.min.css', 'fontawesome.css', 'fontawesome.min.css'] as $headerFile) {
                $cssHeader = (string)$zip->getFromName($root.'css/'.$headerFile);

                if($cssHeader !== '') {
                    break;
                }
            }

            if(!preg_match("@Font Awesome (?P<variant>Free|Pro)\+? (?P<version>[0-9]+\.[0-9]+(?:\.[0-9]+)?)@i", substr($cssHeader, 0, 1000), $packageData)) {
                throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_import_extractdata"), $file));
            }

            $variant = strtolower($packageData['variant']);
            $version = $packageData['version'];
            unset($cssHeader);

            // determine subset (kits / subsetter output)
            $subset = null;
            $hasReadme = $zip->locateName($root.'README.md') !== false;
            $hasOtfs = count(array_filter($entries, static fn($e) => strpos($e, $root.'otfs/') === 0)) > 0;

            // subsetter output (README + otfs) or kit (file name "kit-...", or no all.css = only selected styles)
            $isKit = !$hasAllCss || preg_match('@^kit-@i', $file);

            if(($hasReadme && $hasOtfs) || $isKit) {
                $metaForHash = $zip->getFromName($root.'metadata/icons.yml');

                if($metaForHash === false) {
                    $metaForHash = $zip->getFromName($root.'metadata/icon-families.yml');
                }

                if($metaForHash !== false) {
                    $subset = sha1($metaForHash);
                } elseif($isKit) {
                    $subset = sha1(implode("\n", $entries));
                }
            }

            $package = new rex_fa_package($variant, $version, $subset);
            $log[] = sprintf(rex_i18n::rawMsg('fa_iconpicker_import_log_detected'), ucfirst($variant), $version, (!is_null($subset) ? ' ('.rex_i18n::msg('fa_iconpicker_packages_subset').')' : ''));

            // parse metadata
            $icons = self::parseMetadata($zip, $root, $variant);

            if(count($icons) == 0) {
                throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_import_extractdata"), $file));
            }

            // svg folders and check, which family/style combinations are really part of the package
            $svgDirs = [];

            foreach($entries as $entry) {
                if(strpos($entry, $root.'svgs/') !== 0) {
                    continue;
                }

                $parts = explode('/', substr($entry, strlen($root.'svgs/')));

                if(count($parts) >= 2 && $parts[0] !== '') {
                    $svgDirs[$parts[0]] = true;
                }
                if(count($parts) >= 3 && $parts[1] !== '') {
                    $svgDirs[$parts[0].'/'.$parts[1]] = true;
                }
            }

            $css = (string)$zip->getFromName($root.'css/all.css');
            $combos = [];

            foreach($icons as $icon) {
                foreach($icon['styles'] as $style) {
                    $combos[$style['family'].'/'.$style['style']] = $style;
                }
            }

            $comboDirs = [];

            foreach($combos as $key => $combo) {
                $dir = self::findSvgDir($combo['family'], $combo['style'], $svgDirs);
                // kits: metadata may list all styles of the license, only styles with own css file are part of the kit
                $inCss = ($hasAllCss ?
                    self::comboInCss($combo['family'], $combo['style'], $css, $version) :
                    self::comboHasStyleFile($combo['family'], $combo['style'], $entries, $root)
                );

                if(!$hasAllCss && !$inCss) {
                    unset($combos[$key]);
                    continue;
                }

                if(is_null($dir) && !$inCss && (int)$version >= 6) {
                    unset($combos[$key]);
                    continue;
                }

                $comboDirs[$key] = $dir;
            }

            unset($css);

            // create job
            $jobId = bin2hex(random_bytes(8));
            $jobFolder = self::getJobFolder($jobId);
            rex_dir::create($jobFolder);

            $chunk = [];
            $chunkCount = 0;
            $total = 0;

            foreach($icons as $icon) {
                foreach($icon['styles'] as $style) {
                    $key = $style['family'].'/'.$style['style'];

                    if(!array_key_exists($key, $comboDirs)) {
                        continue;
                    }

                    $chunk[] = [
                        $icon['name'],
                        $icon['code'],
                        $icon['label'],
                        $icon['searchterms'],
                        $style['family'],
                        $style['style'],
                        (!is_null($comboDirs[$key]) ? $root.'svgs/'.$comboDirs[$key].'/'.$icon['name'].'.svg' : null),
                    ];
                    $total++;

                    if(count($chunk) >= self::BATCH_SIZE) {
                        rex_file::put($jobFolder.'chunk-'.$chunkCount.'.json', json_encode($chunk));
                        $chunkCount++;
                        $chunk = [];
                    }
                }
            }

            if(count($chunk) > 0) {
                rex_file::put($jobFolder.'chunk-'.$chunkCount.'.json', json_encode($chunk));
                $chunkCount++;
            }

            unset($icons, $chunk);

            $styles = rex_fa_iconpicker::sortStyles(array_values($combos));
            $log[] = sprintf(rex_i18n::rawMsg('fa_iconpicker_import_log_styles'), count($styles), $total);

            // extract needed folders into package folder
            $addon = rex_addon::get(rex_fa_package::PACKAGE);
            $folders = self::REQUIRED_FOLDERS;

            foreach(self::OPTIONAL_FOLDERS as $folder => $configKey) {
                if($addon->getProperty($configKey, false)) {
                    $folders[] = $folder;
                }
            }

            $extract = [];

            foreach($entries as $entry) {
                if(substr($entry, -1) == '/' || strpos($entry, $root) !== 0) {
                    continue;
                }

                $relative = substr($entry, strlen($root));
                $topFolder = explode('/', $relative)[0];

                if(in_array($topFolder, $folders, true) || preg_match('@^LICENSE@i', $relative)) {
                    $extract[] = $entry;
                }
            }

            $tmpFolder = $jobFolder.'extract'.DIRECTORY_SEPARATOR;
            rex_dir::create($tmpFolder);

            if(!$zip->extractTo($tmpFolder, $extract)) {
                throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_import_unzip"), $file));
            }

            $targetFolder = rex_path::data(rex_fa_iconpicker::getPackageFolder($variant, $version, $subset));

            if(is_dir($targetFolder)) {
                rex_dir::delete($targetFolder);
            }

            rex_dir::create(dirname($targetFolder));

            if(!rename(rtrim($tmpFolder.str_replace('/', DIRECTORY_SEPARATOR, $root), DIRECTORY_SEPARATOR), $targetFolder)) {
                throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_import_move"), $targetFolder));
            }

            rex_dir::delete($tmpFolder);

            // kit: create main css from fontawesome(.min).css, style files are appended in finish() (rex_fa_css::processPackage)
            if(!$hasAllCss) {
                $cssTarget = $targetFolder.DIRECTORY_SEPARATOR.'css'.DIRECTORY_SEPARATOR;

                foreach(['all.css' => ['fontawesome.css', 'fontawesome.min.css'], 'all.min.css' => ['fontawesome.min.css', 'fontawesome.css']] as $mainFile => $sources) {
                    foreach($sources as $source) {
                        if(is_file($cssTarget.$source)) {
                            rex_file::put($cssTarget.$mainFile, (string)rex_file::get($cssTarget.$source));
                            break;
                        }
                    }
                }
            }

            $log[] = sprintf(rex_i18n::rawMsg('fa_iconpicker_import_log_extracted'), count($extract));

            $zip->close();
        } catch (Exception $e) {
            $zip->close();

            if(isset($jobFolder)) {
                rex_dir::delete($jobFolder);
            }

            throw $e;
        }

        // rename zip to normalized name
        $targetZip = $package->getName().'.zip';

        if($targetZip !== $file) {
            rex_file::delete($uploadFolder.$targetZip);
            rex_file::move($zipPath, $uploadFolder.$targetZip);
        }

        // remove existing icons of this package (re-import)
        [$where, $params] = $package->getWhere();
        rex_sql::factory()->setQuery("DELETE FROM ".rex::getTable('fa_icons')." WHERE $where", $params);

        $state = [
            'id' => $jobId,
            'file' => $file,
            'zip' => $targetZip,
            'root' => $root,
            'variant' => $variant,
            'version' => $version,
            'subset' => $subset,
            'package' => $package->getName(),
            'styles' => count($styles),
            'total' => $total,
            'done' => 0,
            'chunks' => $chunkCount,
            'chunk' => 0,
            'status' => ($total > 0 ? 'importing' : 'imported'),
            'log' => $log,
            'createuser' => (rex::getUser() ? rex::getUser()->getLogin() : rex_fa_package::PACKAGE),
        ];

        self::saveState($state);

        return $state;
    }

    /**
     * step 2: insert next chunk of icons
     *
     * @param string $jobId
     * @return array state
     * @throws Exception
     */
    public static function step(string $jobId): array {
        self::raiseLimits();

        $state = self::loadState($jobId);

        if($state['status'] != 'importing') {
            return $state;
        }

        $chunkFile = self::getJobFolder($jobId).'chunk-'.$state['chunk'].'.json';
        $rows = json_decode((string)rex_file::get($chunkFile), true);

        if(!is_array($rows)) {
            throw new Exception(rex_i18n::rawMsg('fa_iconpicker_error_import_job'));
        }

        $zip = new ZipArchive();
        $zipOpened = ($zip->open(self::getUploadFolder().$state['zip']) === true);
        $now = date('Y-m-d H:i:s');

        foreach(array_chunk($rows, self::INSERT_SIZE) as $insertRows) {
            $values = [];
            $params = [];

            foreach($insertRows as $row) {
                $svg = null;

                if($zipOpened && !is_null($row[6])) {
                    $svg = $zip->getFromName($row[6]);
                    $svg = ($svg === false ? null : $svg);
                }

                $values[] = '(?,?,?,?,?,?,?,?,?,?,?,?)';
                array_push($params,
                    $row[0], $row[1], $svg, $row[2], $row[3], $row[4], $row[5],
                    $state['variant'], $state['version'], $state['subset'], $now, $state['createuser']
                );
            }

            rex_sql::factory()->setQuery("
                INSERT INTO ".rex::getTable('fa_icons')."
                    (`name`, code, svg, label, searchterms, family, style, variant, version, subset, createdate, createuser)
                VALUES ".implode(',', $values),
                $params
            );
        }

        if($zipOpened) {
            $zip->close();
        }

        rex_file::delete($chunkFile);

        $state['done'] += count($rows);
        $state['chunk']++;

        if($state['chunk'] >= $state['chunks']) {
            $state['status'] = 'imported';
            $state['log'][] = sprintf(rex_i18n::rawMsg('fa_iconpicker_import_log_icons'), $state['done']);
        }

        self::saveState($state);

        return $state;
    }

    /**
     * step 3: process css, activate, cleanup
     *
     * @param string $jobId
     * @param bool $forceActivation
     * @return array state
     * @throws Exception
     */
    public static function finish(string $jobId, bool $forceActivation = false): array {
        self::raiseLimits();

        $state = self::loadState($jobId);

        if($state['status'] == 'importing') {
            throw new Exception(rex_i18n::rawMsg('fa_iconpicker_error_import_job'));
        }

        $package = new rex_fa_package($state['variant'], $state['version'], $state['subset']);

        if(!rex_fa_iconpicker::fixFontSrcInCss($package->getVariant(), $package->getVersion(), $package->getSubset())) {
            $state['log'][] = rex_i18n::rawMsg('fa_iconpicker_import_log_css_failed');
        } else {
            $state['log'][] = rex_i18n::rawMsg('fa_iconpicker_import_log_css');
        }

        // never replace a configured active package automatically (also not by a newer bundled free version):
        // activate only if forced, if no active package is configured / available or on re-import of the active package
        $activate = $forceActivation ||
                    !rex_fa_iconpicker::hasActivePackage() ||
                    $package->isActive();

        if($activate && rex_fa_package::packageExists($package)) {
            $package->setActive();
            $state['log'][] = rex_i18n::rawMsg('fa_iconpicker_import_log_activated');
        }

        rex_fa_iconpicker::clearMediaManagerCache();

        $state['status'] = 'finished';
        $state['activated'] = $activate;

        rex_dir::delete(self::getJobFolder($jobId));

        return $state;
    }

    /**
     * parse metadata of package into list of icons with family/style combinations
     *
     * @param ZipArchive $zip
     * @param string $root
     * @param string $variant
     * @return array
     * @throws Exception
     */
    private static function parseMetadata(ZipArchive $zip, string $root, string $variant): array {
        $icons = [];

        // FA >= 6.4: icon-families.yml with familyStylesByLicense
        $yaml = $zip->getFromName($root.'metadata/icon-families.yml');

        if($yaml !== false) {
            $data = rex_string::yamlDecode($yaml);
            unset($yaml);

            foreach($data as $name => $params) {
                $byLicense = $params['familyStylesByLicense'] ?? [];
                $list = $byLicense[$variant] ?? [];

                // fallback: all non-free licenses for pro packages (e.g. pro+)
                if(count($list) == 0 && $variant != 'free') {
                    foreach($byLicense as $license => $licenseList) {
                        if($license != 'free') {
                            $list = array_merge($list, $licenseList);
                        }
                    }
                }

                $styles = [];

                foreach($list as $item) {
                    if(!isset($item['family'], $item['style'])) {
                        continue;
                    }

                    $styles[] = self::normalizeStyle((string)$item['family'], (string)$item['style']);
                }

                if(count($styles) == 0) {
                    continue;
                }

                $icons[] = self::iconRow((string)$name, $params, $styles);
            }

            return $icons;
        }

        // FA 5 - 6.3: icons.yml with styles list
        $yaml = $zip->getFromName($root.'metadata/icons.yml');

        if($yaml === false) {
            throw new Exception(rex_i18n::rawMsg("fa_iconpicker_error_import_nometadata"));
        }

        $data = rex_string::yamlDecode($yaml);
        unset($yaml);

        foreach($data as $name => $params) {
            $styles = [];

            foreach(($params['styles'] ?? []) as $style) {
                switch($style) {
                    case 'brands': $styles[] = self::normalizeStyle('brands', 'brands'); break;
                    case 'duotone': $styles[] = self::normalizeStyle('duotone', 'solid'); break;
                    default: $styles[] = self::normalizeStyle('classic', (string)$style); break;
                }
            }

            if(count($styles) > 0) {
                $icons[] = self::iconRow((string)$name, $params, $styles);
            }
        }

        return $icons;
    }

    /**
     * build icon row from metadata
     *
     * @param string $name
     * @param array $params
     * @param array $styles
     * @return array
     */
    private static function iconRow(string $name, array $params, array $styles): array {
        $terms = $params['search']['terms'] ?? [];
        $terms = (is_array($terms) ? $terms : []);

        // aliases (e.g. "home" for "house") are searchable too
        foreach(($params['aliases']['names'] ?? []) as $alias) {
            $terms[] = (string)$alias;
        }

        $terms = array_values(array_unique(array_map('strval', $terms)));

        return [
            'name' => $name,
            'code' => (string)($params['unicode'] ?? ''),
            'label' => (string)($params['label'] ?? $name),
            'searchterms' => json_encode($terms),
            'styles' => array_values(array_unique($styles, SORT_REGULAR)),
        ];
    }

    /**
     * brands are handled as own family
     *
     * @param string $family
     * @param string $style
     * @return array
     */
    private static function normalizeStyle(string $family, string $style): array {
        if($style == 'brands' || $family == 'brands') {
            return ['family' => 'brands', 'style' => 'brands'];
        }

        return ['family' => strtolower($family), 'style' => strtolower($style)];
    }

    /**
     * find svg folder for family/style combination
     *
     * @param string $family
     * @param string $style
     * @param array $svgDirs
     * @return string|null
     */
    private static function findSvgDir(string $family, string $style, array $svgDirs): ?string {
        if($family == 'brands') {
            $candidates = ['brands', 'classic-brands', 'classic/brands'];
        } else {
            $candidates = ["$family-$style", "$family/$style"];

            if($family == 'classic') {
                $candidates[] = $style;
            }
            if($style == 'solid') {
                $candidates[] = $family;
            }
        }

        foreach($candidates as $candidate) {
            if(isset($svgDirs[$candidate])) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * check if package (kit without all.css) has a css file for family/style combination
     *
     * @param string $family
     * @param string $style
     * @param array $entries zip entries
     * @param string $root
     * @return bool
     */
    private static function comboHasStyleFile(string $family, string $style, array $entries, string $root): bool {
        // file names of style css files: solid.css, brands.css, duotone.css (duotone solid), sharp-light.css, duotone-thin.css ...
        $names = [];

        if($family == 'brands' || $style == 'brands') {
            $names[] = 'brands';
        } elseif($family == 'classic') {
            $names[] = $style;
        } else {
            $names[] = $family.'-'.$style;

            if($style == 'solid') {
                $names[] = $family;
            }
        }

        foreach($names as $name) {
            if(in_array($root.'css/'.$name.'.css', $entries, true) || in_array($root.'css/'.$name.'.min.css', $entries, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * check if family/style combination is defined in package css
     *
     * @param string $family
     * @param string $style
     * @param string $css
     * @param string $version
     * @return bool
     */
    private static function comboInCss(string $family, string $style, string $css, string $version): bool {
        if($css === '') {
            return true;
        }

        foreach(explode(' ', rex_fa_iconpicker::getStyleClasses($family, $style, $version)) as $class) {
            if(!preg_match('@\.'.preg_quote($class, '@').'(?![\w\-])@', $css)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array $state
     */
    private static function saveState(array $state): void {
        rex_file::put(self::getJobFolder($state['id']).'state.json', json_encode($state));
    }

    /**
     * @param string $jobId
     * @return array
     * @throws Exception
     */
    public static function loadState(string $jobId): array {
        if(!preg_match('@^[a-f0-9]{16}$@', $jobId)) {
            throw new Exception(rex_i18n::rawMsg('fa_iconpicker_error_import_job'));
        }

        $state = json_decode((string)rex_file::get(self::getJobFolder($jobId).'state.json'), true);

        if(!is_array($state)) {
            throw new Exception(rex_i18n::rawMsg('fa_iconpicker_error_import_job'));
        }

        return $state;
    }

    /**
     * remove stale jobs and partial uploads (older than 1 day)
     */
    public static function cleanupJobs(): void {
        foreach([self::getJobFolder(), self::getUploadFolder().'.parts'.DIRECTORY_SEPARATOR] as $folder) {
            if(!is_dir($folder)) {
                continue;
            }

            foreach(scandir($folder) as $item) {
                if($item == '.' || $item == '..') {
                    continue;
                }

                if(filemtime($folder.$item) < time() - 86400) {
                    is_dir($folder.$item) ? rex_dir::delete($folder.$item) : rex_file::delete($folder.$item);
                }
            }
        }
    }
}
