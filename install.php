<?php
/** @var rex_addon $this */

// database, settings migration, media manager types
include __DIR__.'/install/schema.php';

// default settings for picker widget (keep existing settings on re-install)
require __DIR__.'/lib/rex.fa.settings.php';

// array_key_exists: keys saved as null (unchecked checkboxes) are existing settings, too
$existingConfig = $this->getConfig();

foreach($faIconPickerSettings as $key => $setting) {
    if(!array_key_exists("widget-".$key, $existingConfig)) {
        $this->setConfig("widget-".$key, $setting);
    }
}

if(!array_key_exists('backend-global-css', $existingConfig)) {
    $this->setConfig('backend-global-css', false);
}

// import waiting zips, download latest Font Awesome Free if no package exists, fix css, ensure active package
// no package (e.g. server without internet access): install anyway, the package page offers download and upload
try {
    $errors = rex_fa_migration::run();

    if(count($errors) > 0) {
        rex_logger::factory()->log('warning', 'fa_iconpicker: '.implode(' | ', $errors));
    }
} catch (Throwable $e) {
    rex_logger::logException($e);
}
