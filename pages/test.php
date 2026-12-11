<?php
/**
 * test page: picker fields with typical configurations
 */
$addon = rex_addon::get(rex_fa_package::PACKAGE);
$activePackage = rex_fa_iconpicker::getActivePackage();
$scope = rex_fa_css::SCOPE_CLASS;

if (is_null($activePackage)) {
    echo rex_view::warning($addon->i18n('fa_iconpicker_test_no_package'));
    return;
}

$families = $activePackage->getFamilies();
$hasPro = rex_fa_iconpicker::getActiveVariant() === 'pro';

// [title key, attributes, field type, preview]
$cases = [
    'default' => [[], 'input', false],
    'multiple' => [['data-fa-multiple' => 1, 'data-fa-add-style' => 1], 'input', true],
    'solid' => [['data-fa-families' => 'classic', 'data-fa-styles' => 'solid', 'data-fa-add-style' => 1, 'data-fa-preview-family' => 'classic', 'data-fa-preview-style' => 'solid'], 'input', true],
    'brands' => [['data-fa-families' => 'brands', 'data-fa-preview-family' => 'brands', 'data-fa-preview-style' => 'brands', 'data-fa-add-style' => 1], 'input', true],
    'icons' => [['data-fa-icons' => 'user*,*arrow*,house', 'data-fa-hide-latest-used' => 1], 'input', false],
    'code' => [['data-fa-insert-value' => 'code'], 'input', false],
    'compact' => [['data-fa-columns' => 6, 'data-fa-rows' => 4, 'data-fa-style-selector' => 0, 'data-fa-details-on-hover' => 0, 'data-fa-movable' => 0], 'input', false],
    'events' => [['data-fa-onbeforeselect' => 'faIconpickerTestBeforeSelect', 'data-fa-onselect' => 'faIconpickerTestSelect'], 'input', false],
    'svg' => [['data-fa-insert-value' => 'svg'], 'textarea', true],
];

// sharp / duotone only if available in active package (pro)
if ($hasPro && in_array('sharp', $families, true)) {
    $cases = array_slice($cases, 0, 3, true)
        + ['sharp' => [['data-fa-families' => 'sharp*', 'data-fa-styles' => 'thin,light', 'data-fa-add-style' => 1, 'data-fa-preview-family' => 'sharp', 'data-fa-preview-style' => 'thin'], 'input', true]]
        + array_slice($cases, 3, null, true);
}

$content = '<p>'.rex_i18n::rawMsg('fa_iconpicker_test_intro', rex_escape(rex_fa_iconpicker::getActiveVariant().' '.rex_fa_iconpicker::getActiveVersion())).'</p>';
$content .= '<div class="fa-iconpicker-test">';

foreach ($cases as $key => [$attributes, $type, $preview]) {
    $id = 'fa-iconpicker-test-'.$key;
    $attributes = ['id' => $id, 'class' => 'form-control rex-fa-iconpicker'] + $attributes;

    // attribute code shown to user (without id/class form-control)
    $code = '<'.($type === 'textarea' ? 'textarea' : 'input type="text"').' class="rex-fa-iconpicker"';
    foreach ($attributes as $attr => $value) {
        if (str_starts_with($attr, 'data-fa-')) {
            $code .= ' '.$attr.'="'.$value.'"';
        }
    }
    $code .= $type === 'textarea' ? '></textarea>' : ' />';

    $field = $type === 'textarea'
        ? '<textarea'.rex_string::buildAttributes($attributes + ['rows' => 6]).'></textarea>'
        : '<input type="text"'.rex_string::buildAttributes($attributes).' />';

    $content .= '<div class="form-group fa-iconpicker-test-case">';
    $content .= '<label for="'.$id.'">'.$addon->i18n('fa_iconpicker_test_'.$key.'_title').'</label>';
    $content .= '<p class="help-block">'.rex_i18n::rawMsg('fa_iconpicker_test_'.$key.'_text').'</p>';
    $content .= '<div class="fa-iconpicker-test-row">';
    $content .= '<div class="fa-iconpicker-test-field">'.$field.'</div>';

    if ($preview) {
        $content .= '<div class="fa-iconpicker-test-preview '.$scope.'" data-preview-for="'.$id.'" data-preview-type="'.($type === 'textarea' ? 'svg' : 'class').'"></div>';
    }

    $content .= '</div>';
    $content .= '<pre class="fa-iconpicker-test-code"><code>'.rex_escape($code).'</code></pre>';

    if ($key === 'events') {
        $content .= '<pre class="fa-iconpicker-test-log" id="fa-iconpicker-test-log">–</pre>';
    }

    $content .= '</div>';
}

// dynamically added fields (like repeaters)
$content .= '<div class="form-group fa-iconpicker-test-case">';
$content .= '<label>'.$addon->i18n('fa_iconpicker_test_dynamic_title').'</label>';
$content .= '<p class="help-block">'.rex_i18n::rawMsg('fa_iconpicker_test_dynamic_text').'</p>';
$content .= '<div id="fa-iconpicker-test-dynamic"></div>';
$content .= '<p><button type="button" class="btn btn-default" id="fa-iconpicker-test-dynamic-add"><i class="rex-icon fa-plus"></i> '.$addon->i18n('fa_iconpicker_test_dynamic_add').'</button></p>';
$content .= '<pre class="fa-iconpicker-test-log" id="fa-iconpicker-test-dynamic-log">–</pre>';
$content .= '</div>';

$content .= '</div>';

$fragment = new rex_fragment();
$fragment->setVar('class', 'edit', false);
$fragment->setVar('title', $addon->i18n('fa_iconpicker_test_title'), false);
$fragment->setVar('body', $content, false);
echo $fragment->parse('core/page/section.php');
?>
<script>
    const faIconpickerTestTokens = <?= json_encode(rex_fa_iconpicker::getStyleClassTokens()) ?>;

    // event handler examples (global functions, referenced by name)
    function faIconpickerTestLog(text) {
        let log = document.getElementById('fa-iconpicker-test-log');
        log.textContent = (new Date()).toLocaleTimeString() + '  ' + text + '\n' + (log.textContent == '–' ? '' : log.textContent);
    }

    function faIconpickerTestBeforeSelect(button, target) {
        faIconpickerTestLog('onbeforeselect: ' + $(button).attr('data-name'));
        return true; // return false would cancel the selection
    }

    function faIconpickerTestSelect(name, deleted, target) {
        faIconpickerTestLog('onselect: ' + name + (deleted ? ' (deleted)' : '') + ' → "' + $(target).val() + '"');
    }

    $(document).on('rex:ready', function () {
        // dynamic fields: added/removed without picker specific code, values are reported via native events
        let dynamic = document.getElementById('fa-iconpicker-test-dynamic');
        let dynamicLog = document.getElementById('fa-iconpicker-test-dynamic-log');
        let dynamicCount = 0;

        $('#fa-iconpicker-test-dynamic-add').off('click').on('click', function () {
            let row = document.createElement('div');
            row.className = 'fa-iconpicker-test-row';
            row.style.marginBottom = '8px';
            row.innerHTML = '<div class="fa-iconpicker-test-field"><input type="text" class="form-control rex-fa-iconpicker" data-fa-multiple="1" placeholder="#' + (++dynamicCount) + '" /></div>' +
                            '<button type="button" class="btn btn-delete"><i class="rex-icon fa-trash"></i></button>';

            row.querySelector('button').addEventListener('click', () => row.remove());
            // native listener (like alpine x-model)
            row.querySelector('input').addEventListener('input', function () {
                dynamicLog.textContent = this.placeholder + ' input: "' + this.value + '"\n' + (dynamicLog.textContent == '–' ? '' : dynamicLog.textContent);
            });

            dynamic.appendChild(row);
        });

        $('.fa-iconpicker-test-preview').each(function () {
            let preview = $(this);
            let field = $('#' + preview.attr('data-preview-for'));

            let render = function () {
                let value = $.trim(field.val() || '');
                preview.empty();

                if (value == '') {
                    return;
                }

                // svg: parse and only accept svg elements (no scripts / handlers)
                if (preview.attr('data-preview-type') == 'svg') {
                    let doc = new DOMParser().parseFromString('<div>' + value + '</div>', 'text/html');

                    doc.querySelectorAll('div > svg').forEach(function (svg) {
                        svg.querySelectorAll('script, foreignObject').forEach((el) => el.remove());
                        svg.querySelectorAll('*').forEach(function (el) {
                            [...el.attributes].forEach((a) => { if (/^on/i.test(a.name)) el.removeAttribute(a.name); });
                        });
                        preview.append(document.importNode(svg, true));
                    });
                    return;
                }

                // classes: style tokens + one <i> per icon name
                let tokens = value.split(/\s+/);
                let styleTokens = tokens.filter((t) => faIconpickerTestTokens.indexOf(t) !== -1);
                tokens.filter((t) => styleTokens.indexOf(t) === -1).forEach(function (name) {
                    preview.append($('<i>').attr('class', styleTokens.concat([name]).join(' ')));
                });
            };

            field.on('change keyup', render);
            render();
        });
    });
</script>
