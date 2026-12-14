<?php
/**
 * file based migration / setup, runs after install and once after each update (with classes of new version)
 *
 * - import zips waiting in the upload folder
 * - download and import the latest Font Awesome Free 7.x if no package is installed yet
 * - rewrite css of all packages (relative font urls, scoped backend css)
 * - ensure a valid active package
 *
 * @author   Peter Schulze [p.schulze@bitshifters.de]
 */

class rex_fa_migration
{
    /**
     * run migration if not done for current addon version
     *
     * @return bool true if migration was executed
     */
    public static function runIfNeeded(): bool {
        $addon = rex_addon::get(rex_fa_package::PACKAGE);

        if($addon->getConfig('migrated-version') === $addon->getVersion()) {
            return false;
        }

        self::run();
        return true;
    }

    /**
     * @return array errors
     */
    public static function run(): array {
        $addon = rex_addon::get(rex_fa_package::PACKAGE);
        $errors = [];

        rex_fa_importer::raiseLimits();

        // folders
        $uploadFolder = rex_fa_importer::getUploadFolder();
        rex_dir::create($uploadFolder);
        rex_dir::create(rex_path::data(rex_fa_package::PACKAGE_PATH.'free'));
        rex_dir::create(rex_path::data(rex_fa_package::PACKAGE_PATH.'pro'));

        // import pending zips
        try {
            $errors = rex_fa_package::import(null, false);
        } catch (Exception $e) {
            $errors[] = $e->getMessage();
        }

        // no package at all: load latest Font Awesome Free (not shipped with the addon anymore)
        if(count(rex_fa_iconpicker::getPackages()) == 0) {
            try {
                rex_fa_downloader::downloadAndImport();
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        // css of all packages
        foreach(rex_fa_iconpicker::getPackages() as $package) {
            rex_fa_iconpicker::fixFontSrcInCss($package->getVariant(), $package->getVersion(), $package->getSubset());
        }

        // active package: keep configured one, fallback to latest only if none is configured / available
        if(!rex_fa_iconpicker::hasActivePackage()) {
            $latest = rex_fa_package::getLatestPackage();

            if(rex_fa_package::packageExists($latest)) {
                $latest->setActive();
            }
        }

        rex_fa_iconpicker::clearMediaManagerCache();

        $addon->setConfig('migrated-version', $addon->getVersion());

        return $errors;
    }
}
