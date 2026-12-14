<?php
/** @var rex_addon $this */

// NOTE: classes of the previous addon version may be loaded during update, so only plain code is used here.
// file based migration (bundled package, css rewriting) runs with the new classes on the next backend request,
// see rex_fa_migration::runIfNeeded() in boot.php

include __DIR__.'/install/schema.php';

if(!$this->hasConfig('backend-global-css')) {
    $this->setConfig('backend-global-css', false);
}
