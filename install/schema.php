<?php
/**
 * database schema, data migration and media manager types
 *
 * used by install.php AND update.php - therefore plain code without addon classes
 * (on update the classes of the old version may be loaded already)
 */

$faAddon = rex_addon::get('fa_iconpicker');
$faTable = rex_sql_table::get(rex::getTable('fa_icons'));
$faHadWeightColumn = $faTable->exists() && $faTable->hasColumn('weight');

$faTable
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('name', 'varchar(100)'))
    ->ensureColumn(new rex_sql_column('code', 'varchar(10)'))
    ->ensureColumn(new rex_sql_column('svg', 'mediumtext', true, null))
    ->ensureColumn(new rex_sql_column('label', 'varchar(191)'))
    ->ensureColumn(new rex_sql_column('searchterms', 'text', true))
    ->ensureColumn(new rex_sql_column('family', 'varchar(40)', false, 'classic'))
    ->ensureColumn(new rex_sql_column('style', 'varchar(40)', false, 'regular'))
    ->ensureColumn(new rex_sql_column('variant', "enum('free','pro')"))
    ->ensureColumn(new rex_sql_column('version', 'varchar(20)'))
    ->ensureColumn(new rex_sql_column('subset', 'varchar(40)', true))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime', false, 'CURRENT_TIMESTAMP'))
    ->ensureColumn(new rex_sql_column('createuser', 'varchar(192)', false, ''))
    ->ensureIndex(new rex_sql_index('package_style', ['variant', 'version', 'subset', 'family', 'style']))
    ->ensureIndex(new rex_sql_index('package_name', ['variant', 'version', 'subset', 'name']))
    ->ensure();

// migrate weight letters (< 2.0) to family/style
if($faHadWeightColumn) {
    rex_sql::factory()->setQuery("
        UPDATE ".rex::getTable('fa_icons')."
        SET
            family = CASE weight WHEN 'D' THEN 'duotone' WHEN 'B' THEN 'brands' ELSE 'classic' END,
            style = CASE weight WHEN 'T' THEN 'thin' WHEN 'L' THEN 'light' WHEN 'R' THEN 'regular' WHEN 'B' THEN 'brands' ELSE 'solid' END
    ");

    rex_sql_table::get(rex::getTable('fa_icons'))->removeColumn('weight')->ensure();
}

// migrate widget settings (< 2.0)
if($faAddon->hasConfig('widget-weights')) {
    $faWeights = strtoupper((string)$faAddon->getConfig('widget-weights'));
    $faFamilies = [];
    $faStyles = [];
    $faMap = ['T' => 'thin', 'L' => 'light', 'R' => 'regular', 'S' => 'solid'];

    foreach(str_split($faWeights) as $faWeight) {
        if(isset($faMap[$faWeight])) {
            $faFamilies['classic'] = true;
            $faStyles[$faMap[$faWeight]] = true;
        } elseif($faWeight == 'D') {
            $faFamilies['duotone'] = true;
            $faStyles['solid'] = true;
        } elseif($faWeight == 'B') {
            $faFamilies['brands'] = true;
        }
    }

    $faAll = (strlen($faWeights) >= 6 || $faWeights === '');
    $faAddon->setConfig('widget-families', $faAll ? '*' : implode(',', array_keys($faFamilies)));
    $faAddon->setConfig('widget-styles', $faAll || count($faStyles) == 0 ? '*' : implode(',', array_keys($faStyles)));
    $faAddon->removeConfig('widget-weights');
}

if($faAddon->hasConfig('widget-preview-weight')) {
    $faPreview = [
        'T' => ['classic', 'thin'], 'L' => ['classic', 'light'], 'R' => ['classic', 'regular'],
        'S' => ['classic', 'solid'], 'D' => ['duotone', 'solid'], 'B' => ['brands', 'brands'],
    ][strtoupper((string)$faAddon->getConfig('widget-preview-weight'))] ?? ['classic', 'regular'];

    $faAddon->setConfig('widget-preview-family', $faPreview[0]);
    $faAddon->setConfig('widget-preview-style', $faPreview[1]);
    $faAddon->removeConfig('widget-preview-weight');
}

foreach(['widget-add-weight' => 'widget-add-style', 'widget-weight-selector' => 'widget-style-selector'] as $faOld => $faNew) {
    if($faAddon->hasConfig($faOld)) {
        $faAddon->setConfig($faNew, $faAddon->getConfig($faOld));
        $faAddon->removeConfig($faOld);
    }
}

// media manager types
foreach([
    'font-awesome' => ['effect' => 'font_awesome_path', 'description' => 'fa_iconpicker_mm_description'],
    'font-awesome-font-src' => ['effect' => 'font_awesome_fontsrc_path', 'description' => 'fa_iconpicker_mm_fontsrc_description'],
] as $faTypeName => $faType) {
    $faExisting = rex_sql::factory()->getArray("SELECT id FROM ".rex::getTable('media_manager_type')." WHERE name = :name", [':name' => $faTypeName]);

    if(count($faExisting) > 0) {
        continue;
    }

    $faSql = rex_sql::factory();
    $faSql->setTable(rex::getTable("media_manager_type"));
    $faSql->setValues([
        "name" => $faTypeName,
        "description" => rex_i18n::rawMsg($faType['description']),
    ]);
    $faSql->addGlobalCreateFields();
    $faSql->addGlobalUpdateFields();
    $faSql->insert();

    $faEffect = rex_sql::factory();
    $faEffect->setTable(rex::getTable("media_manager_type_effect"));
    $faEffect->setValues([
        "type_id" => $faSql->getLastId(),
        "effect" => $faType['effect'],
        "parameters" => '{}',
        "priority" => 1,
    ]);
    $faEffect->addGlobalCreateFields();
    $faEffect->addGlobalUpdateFields();
    $faEffect->insert();
}

// run file based migration (css rewriting, bundled package import) on next backend request with new classes
$faAddon->setConfig('migrated-version', '');
