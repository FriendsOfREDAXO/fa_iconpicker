<?php
/** @var rex_addon $this */

$csrf = rex_csrf_token::factory('fa_iconpicker_packages');
$messages = '';

// handle activation / delete requests
if((rex_request("make-active", "int") == 1 || rex_request("delete", "int") == 1) && $csrf->isValid()) {
    $variant = rex_request("variant", "string", "");
    $version = rex_request("version", "string", "");
    $subset = rex_request("subset", "string", "");

    if(trim($variant) != "" && trim($version) != "") {
        $package = new rex_fa_package($variant, $version, ($subset == "" ? null : $subset));

        if (rex_fa_package::packageExists($package)) {
            if(rex_request("make-active", "int") == 1) {
                $package->setActive();
                $messages .= rex_view::success(sprintf(rex_i18n::msg('fa_iconpicker_info_activated'), rex_escape(ucfirst($package->getVariant()).' '.$package->getVersion())));
            } elseif(!$package->isActive()) {
                $package->delete();
                $messages .= rex_view::success(sprintf(rex_i18n::msg('fa_iconpicker_info_deleted'), rex_escape(ucfirst($package->getVariant()).' '.$package->getVersion())));
            }
        }
    }
} elseif(rex_request("make-active", "int") == 1 || rex_request("delete", "int") == 1) {
    $messages .= rex_view::error(rex_i18n::msg('csrf_token_invalid'));
}

echo $messages;

if(count(rex_fa_iconpicker::getPackages()) == 0) {
    echo rex_view::warning(rex_i18n::msg('fa_iconpicker_info_nopackage_active'));
}

/**
 * render package table
 *
 * @param rex_fa_package[] $packages
 * @param string $emptyMessage
 * @param rex_csrf_token $csrf
 * @return string
 */
$renderPackages = static function(array $packages, string $emptyMessage, rex_csrf_token $csrf): string {
    $html = '
    <div class="rex-fa-packages-wrapper">
        <table class="table table-striped table-hover">
            <thead>
                <tr>
                    <th>'.rex_i18n::msg("fa_iconpicker_version").'</th>
                    <th>'.rex_i18n::msg("fa_iconpicker_icons").'</th>
                    <th>'.rex_i18n::msg("fa_iconpicker_weights").'</th>
                    <th class="actions">'.rex_i18n::msg("fa_iconpicker_actions").'</th>
                </tr>
            </thead>
            <tbody>';

    if(count($packages) == 0) {
        $html .= '<tr><td colspan="4" class="text-center"><br /><i>'.$emptyMessage.'</i></td></tr>';
    }

    foreach($packages as $pack) {
        $version = explode(".", $pack->getVersion());
        $version[0] = '<span class="version v-'.(int)$version[0].'">'.rex_escape($version[0]).'</span>';
        $version = implode(".", $version);

        $styles = [];

        foreach($pack->getStylesByFamily() as $family => $familyStyles) {
            $styles[] = '<span class="family"><strong>'.rex_escape(rex_fa_iconpicker::getFamilyLabel($family)).'</strong>'.
                        ($family != 'brands' ? ': '.rex_escape(implode(', ', array_map([rex_fa_iconpicker::class, 'getStyleLabel'], $familyStyles))) : '').
                        '</span>';
        }

        $html .= '
            <tr'.($pack->isActive() ? ' class="active"' : '').'>
                <td class="title">'.$version.'</td>
                <td class="icons">'.
                    number_format($pack->getIconCount(), 0, ',', '.').
                    (!is_null($pack->getSubset()) ? '<span class="subset" data-toggle="tooltip" data-placement="top" title="'.rex_i18n::msg("fa_iconpicker_packages_subset").'">S</span>' : '').
                '</td>
                <td class="weights">'.implode('', $styles).'</td>
                <td class="actions">';

        if(!$pack->isActive()) {
            $html .= '
                <form action="'.rex_url::currentBackendPage().'" method="post">
                    '.$csrf->getHiddenField().'
                    <button class="btn btn-primary" name="make-active" value="1" data-toggle="tooltip" data-placement="top" title="'.rex_i18n::msg("fa_iconpicker_action_makedefault").'"><i class="rex-icon fa-check"></i></button>
                    <button class="btn btn-delete cancel" name="delete" value="1" data-toggle="tooltip" data-placement="top" title="'.rex_i18n::msg("fa_iconpicker_action_delete").'"><i class="rex-icon fa-trash"></i></button>
                    <input type="hidden" name="variant" value="'.rex_escape($pack->getVariant()).'" />
                    <input type="hidden" name="version" value="'.rex_escape($pack->getVersion()).'" />
                    <input type="hidden" name="subset" value="'.rex_escape((string)$pack->getSubset()).'" />
                </form>';
        } else {
            $html .= '<i>'.rex_i18n::msg("fa_iconpicker_active_package").'</i>';
        }

        $html .= '</td></tr>';
    }

    return $html.'</tbody></table></div>';
};

echo '<div class="row"><div class="col-lg-8">';

$fragment = new rex_fragment();
$fragment->setVar('title', rex_i18n::msg('fa_iconpicker_packages_pro'), false);
$fragment->setVar('body', $renderPackages(rex_fa_iconpicker::getPackages("pro"), rex_i18n::msg("fa_iconpicker_info_nopackages_pro"), $csrf), false);
echo $fragment->parse('core/page/section.php');

$fragment = new rex_fragment();
$fragment->setVar('title', rex_i18n::msg('fa_iconpicker_packages_free'), false);
$fragment->setVar('body', $renderPackages(rex_fa_iconpicker::getPackages("free"), rex_i18n::msg("fa_iconpicker_info_nopackages_free"), $csrf), false);
echo $fragment->parse('core/page/section.php');

echo '</div><div class="col-lg-4">';

// upload packages (chunked, step-wise import with progress)
$chunkSize = rex_api_fa_iconpicker_packages::getChunkSize();
$maxSize = (int)round(rex_api_fa_iconpicker_packages::MAX_UPLOAD_SIZE / 1024 / 1024);
$apiParams = rex_api_fa_iconpicker_packages::getUrlParams();

$limits = sprintf(
    rex_i18n::rawMsg('fa_iconpicker_upload_limits'),
    $maxSize,
    round($chunkSize / 1024 / 1024, 1),
    rex_escape((string)ini_get('upload_max_filesize')),
    rex_escape((string)ini_get('post_max_size')),
    rex_escape((string)ini_get('memory_limit')),
    rex_escape((string)ini_get('max_execution_time'))
);

// latest Font Awesome Free from GitHub (cached release info)
$release = rex_fa_downloader::getLatestReleaseOrNull();
$download = '<div class="fa-picker-download">';

if(is_null($release)) {
    $download .= '<p>'.rex_i18n::rawMsg('fa_iconpicker_download_unavailable').'</p>';
} else {
    $download .= '<p>'.rex_i18n::rawMsg('fa_iconpicker_download_info').'</p>';
    $download .= '<p>'.sprintf(rex_i18n::rawMsg('fa_iconpicker_download_latest'), rex_escape($release['version'])).
                 ($release['size'] > 0 ? ' <span class="text-muted">('.number_format($release['size'] / 1024 / 1024, 1, ',', '.').' MB)</span>' : '').'</p>';

    if(rex_fa_downloader::isInstalled($release)) {
        $download .= '<p class="text-success"><i class="rex-icon fa-check"></i> '.rex_i18n::msg('fa_iconpicker_download_installed').'</p>';
    } else {
        $download .= '<button class="btn btn-primary" type="button" id="rex-fa-download-latest">'.
                     '<i class="rex-icon fa-download"></i> '.rex_escape(sprintf(rex_i18n::msg('fa_iconpicker_download_action'), $release['version'])).'</button>';
    }
}

$download .= '</div>';

$upload = '
<div id="fa-picker-upload-panel"
     data-api="'.rex_escape(json_encode($apiParams)).'"
     data-chunk-size="'.$chunkSize.'"
     data-max-filesize="'.$maxSize.'">
    '.$download.'
    <hr />
    <form action="'.rex_url::backendController(['page' => rex_be_controller::getCurrentPage()]).'" class="dropzone files-container" id="fa-picker-upload">
        <div class="fallback"><p>'.rex_i18n::msg('fa_iconpicker_dropzone_dictFallbackMessage').'</p></div>
    </form>
    <div class="rex-form-panel-footer dropzone-actions hidden">
        <div class="btn-toolbar">
            <button class="btn btn-save" type="button" id="rex-fa-start-upload">'.rex_i18n::msg("fa_iconpicker_action_startupload").'</button>
            <button class="btn btn-warning cancel" type="button" id="rex-fa-clear-queue">'.rex_i18n::msg("fa_iconpicker_action_clearqueue").'</button>
        </div>
    </div>
    <div class="fa-picker-import-status hidden">
        <h4>'.rex_i18n::msg('fa_iconpicker_import_status').'</h4>
        <div class="fa-picker-import-jobs"></div>
        <div class="fa-picker-import-done hidden">
            <a class="btn btn-primary" href="'.rex_url::currentBackendPage().'">'.rex_i18n::msg('fa_iconpicker_action_reload').'</a>
        </div>
    </div>
    <p class="help-block fa-picker-upload-limits">'.$limits.'</p>
</div>';

$fragment = new rex_fragment();
$fragment->setVar('title', rex_i18n::msg('fa_iconpicker_packages_upload'), false);
$fragment->setVar('body', $upload, false);
echo $fragment->parse('core/page/section.php');

// backend integration info
$fragment = new rex_fragment();
$fragment->setVar('title', rex_i18n::msg('fa_iconpicker_backend_integration'), false);
$fragment->setVar('body', '<p>'.sprintf(rex_i18n::rawMsg('fa_iconpicker_backend_integration_info'), rex_fa_css::SCOPE_CLASS).'</p>', false);
echo $fragment->parse('core/page/section.php');

echo '</div></div>';
