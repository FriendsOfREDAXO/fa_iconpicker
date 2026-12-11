<?php
/** @var rex_addon $this */

// database, settings migration, media manager types
include __DIR__.'/install/schema.php';

// default settings for picker widget (keep existing settings on re-install)
require __DIR__.'/lib/rex.fa.settings.php';

foreach($faIconPickerSettings as $key => $setting) {
    if(!$this->hasConfig("widget-".$key)) {
        $this->setConfig("widget-".$key, $setting);
    }
}

if(!$this->hasConfig('backend-global-css')) {
    $this->setConfig('backend-global-css', false);
}

// import bundled package, fix css of existing packages, ensure active package
try {
    $errors = rex_fa_migration::run();

    if(is_null(rex_fa_iconpicker::getActiveVariant())) {
        throw new Exception(count($errors) > 0 ? implode("<br />", $errors) : rex_i18n::msg('fa_iconpicker_error_no_package'));
    }
} catch (Exception $e) {
    $this->setProperty('installmsg', $e->getMessage());
    $this->setProperty('install', false);
}
