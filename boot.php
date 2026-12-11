<?php
/** @var rex_addon $this */

// add perm for picker usage
rex_perm::register("fa_iconpicker[picker]", "Icon-Pickers: Nutzung des Widgets", rex_perm::GENERAL);
rex_perm::register("fa_iconpicker[settings]", "Icon-Picker: Einstellungen & Management der Pakete", rex_perm::GENERAL);

if (rex_addon::get('media_manager')->isAvailable()) {
    rex_media_manager::addEffect(rex_effect_font_awesome_path::class);
    rex_media_manager::addEffect(rex_effect_font_awesome_fontsrc_path::class);
}

if (!rex::isBackend()) {
    return;
}

// file based migration after install/update (bundled package, css rewriting), runs once per addon version
rex_extension::register('PACKAGES_INCLUDED', static function () {
    if (!rex::getUser()) {
        return;
    }

    try {
        rex_fa_migration::runIfNeeded();
    } catch (Throwable $e) {
        rex_logger::logException($e);
    }
});

// push translation data, settings and package info for the picker
rex_extension::register('PAGE_HEADER', function (rex_extension_point $ep) {
    if (!rex::getUser()) {
        return $ep->getSubject();
    }

    $file = rex_path::addon(rex_fa_package::PACKAGE)."lang".DIRECTORY_SEPARATOR.rex_i18n::getLocale().'.lang';

    if (!file_exists($file)) {
        $file = rex_path::addon(rex_fa_package::PACKAGE)."lang".DIRECTORY_SEPARATOR.'de_de.lang';
    }

    $faPickerTranslations = [];

    if (($content = rex_file::get($file)) && preg_match_all('/^([^=\s#]+)\h*=\h*(\S.*)(?<=\S)/m', $content, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $faPickerTranslations[$match[1]] = $match[2];
        }
    }

    // ensure all config params are present
    require rex_path::addon(rex_fa_package::PACKAGE)."lib/rex.fa.settings.php";
    $currentConfig = rex_addon::get(rex_fa_package::PACKAGE)->getConfig();
    $config = [];

    foreach ($faIconPickerSettings as $key => $installValue) {
        // array_key_exists: unchecked checkboxes are saved as null/"" and must not fall back to the (possibly true) default
        $value = array_key_exists("widget-".$key, $currentConfig) ? $currentConfig["widget-".$key] : $installValue;

        switch (gettype($installValue)) {
            case 'boolean': $value = (bool)$value; break;
            case 'integer': $value = (int)$value; break;
        }

        $config[$key] = $value;
    }

    $package = [
        'variant' => rex_fa_iconpicker::getActiveVariant(),
        'version' => rex_fa_iconpicker::getActiveVersion(),
        'subset' => rex_fa_iconpicker::getActiveSubset(),
        'scopeClass' => rex_fa_css::SCOPE_CLASS,
    ];

    $jsFile = rex_path::addonAssets(rex_fa_package::PACKAGE, "js/fa-iconpicker.js");

    return $ep->getSubject().'
        <!-- fa picker addon -->
        <script type="text/javascript">
            let FAPickerAddonI18N = '.json_encode($faPickerTranslations).';
            let FAPickerSettings = '.json_encode($config).';
            let FAPickerPackage = '.json_encode($package).';
        </script>
        <script src="'.rex_url::addonAssets(rex_fa_package::PACKAGE, "js/fa-iconpicker.js").'?buster='.(file_exists($jsFile) ? filemtime($jsFile) : 0).'"></script>
        <!-- end fa picker addon -->
    ';
}, rex_extension::LATE);

rex_view::addCssFile($this->getAssetsUrl('css/rex-fa-icons-backend.css'));

if (strpos(rex_request('page', 'string', ''), 'fa_iconpicker') === 0) {
    rex_view::addJsFile($this->getAssetsUrl('js/vendor/dropzone-6.3.5/dist/dropzone-min.js'));
    rex_view::addCssFile($this->getAssetsUrl('js/vendor/dropzone-6.3.5/dist/basic.css'));
    rex_view::addCssFile($this->getAssetsUrl('js/vendor/dropzone-6.3.5/dist/dropzone.css'));
    rex_view::addJsFile($this->getAssetsUrl('js/fa-iconpicker-packages.js'));
}

// package css in backend: scoped by default (only active inside ".rex-fa-scope"), so it never collides with
// the Font Awesome version of REDAXO itself (be_style); optionally the unscoped package css can be loaded too
rex_extension::register('PACKAGES_INCLUDED', static function () {
    if (!rex::getUser() || !rex_addon::get('media_manager')->isAvailable()) {
        return;
    }

    $scopedUrl = rex_fa_iconpicker::getScopedCssUrl();

    if (!is_null($scopedUrl)) {
        rex_view::addCssFile($scopedUrl);
    }

    if (rex_addon::get(rex_fa_package::PACKAGE)->getConfig('backend-global-css') && !is_null(rex_fa_iconpicker::getCssUrl())) {
        rex_view::addCssFile(rex_fa_iconpicker::getCssUrl());
    }
}, rex_extension::LATE);
