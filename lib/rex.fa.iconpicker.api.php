<?php

/**
 * requests like "/?rex-api-call=fa_iconpicker[&method=<METHOD>]" | add further url params as you need
 * @author Peter Schulze | p.schulze@bitshifters.de
 */
class rex_api_fa_iconpicker extends rex_api_function
{
    protected $published = false;  // backend only

    /**
     * allowed sort fields
     */
    private const SORT_FIELDS = ['id', 'name', 'label', 'code', 'createdate'];

    function execute() {
        $package = rex_fa_iconpicker::getActivePackage();

        if(is_null($package)) {
            $this->sendJson(['errorcode' => 2, 'message' => 'no active package'], rex_response::HTTP_INTERNAL_ERROR);
        }

        try {
            switch(rex_request("method", "string")) {
                /**
                 * available family/style combinations of active package (filtered by picker settings)
                 */
                case 'get-styles':
                    $this->sendJson($this->getStyles($package));

                /**
                 * get svg code for icon id
                 */
                case 'get-icon-svg':
                    $iconSVG = rex_sql::factory()->getArray("
                        SELECT svg
                        FROM " . rex::getTable('fa_icons') . "
                        WHERE id = :id
                    ", [':id' => rex_request("icon-id", "int")]);

                    if(!isset($iconSVG[0]['svg'])) {
                        throw new Exception("cannot find SVG code for icon id: ". rex_request("icon-id", "int", -1));
                    }

                    rex_response::cleanOutputBuffers();
                    rex_response::setStatus(rex_response::HTTP_OK);
                    rex_response::sendContent($iconSVG[0]['svg'], 'text/plain');
                    exit();

                /**
                 * search icons > load pages
                 */
                default:
                    $this->sendJson($this->search($package));
            }
        } catch(Exception $e) {
            $this->sendJson(['errorcode' => 1, 'message' => $e->getMessage()], rex_response::HTTP_INTERNAL_ERROR);
        }
    }

    /**
     * condition for custom icon list (wildcards with *)
     *
     * @param array $params
     * @param string $column
     * @return string|null
     */
    private function getIconsCondition(array &$params, string $column = '`name`'): ?string {
        $icons = preg_split("/[\s,]+/", trim(rex_request("icons", "string", "")), -1, PREG_SPLIT_NO_EMPTY);
        $conditions = [];

        foreach($icons as $idx => $icon) {
            $icon = preg_replace('@^fa-@', '', trim($icon));

            if($icon === '') {
                continue;
            }

            $conditions[] = "$column LIKE :icon$idx";
            $params[":icon$idx"] = str_replace("*", "%", addcslashes($icon, '%_'));
        }

        return (count($conditions) > 0 ? '('.implode(' OR ', $conditions).')' : null);
    }

    /**
     * styles of active package, filtered by "families"/"styles" filters and custom icon list
     *
     * @param rex_fa_package $package
     * @return array
     * @throws rex_sql_exception
     */
    private function getStyles(rex_fa_package $package): array {
        $styles = $package->getStyles();
        $familiesFilter = rex_request('families', 'string', '*');
        $stylesFilter = rex_request('styles', 'string', '*');

        // restrict to combinations containing at least one of the allowed icons
        [$where, $params] = $package->getWhere();
        $iconsCondition = $this->getIconsCondition($params);

        if(!is_null($iconsCondition)) {
            $rows = rex_sql::factory()->getArray("
                SELECT DISTINCT family, style
                FROM ".rex::getTable('fa_icons')."
                WHERE $where AND $iconsCondition
            ", $params);

            $existing = array_map(static fn($row) => $row['family'].'/'.$row['style'], $rows);
            $styles = array_values(array_filter($styles, static fn($s) => in_array($s['family'].'/'.$s['style'], $existing, true)));
        }

        $result = [];
        $families = [];

        foreach($styles as $style) {
            if(!rex_fa_iconpicker::matchesFilter($style['family'], $familiesFilter) ||
               ($style['family'] != 'brands' && !rex_fa_iconpicker::matchesFilter($style['style'], $stylesFilter))) {
                continue;
            }

            $result[] = [
                'key' => $style['family'].'/'.$style['style'],
                'family' => $style['family'],
                'style' => $style['style'],
                'familyLabel' => rex_fa_iconpicker::getFamilyLabel($style['family']),
                'styleLabel' => rex_fa_iconpicker::getStyleLabel($style['style']),
                'short' => rex_fa_iconpicker::getStyleShortCode($style['style']),
                'classes' => rex_fa_iconpicker::getStyleClasses($style['family'], $style['style'], $package->getVersion()),
            ];

            $families[$style['family']] = [
                'family' => $style['family'],
                'label' => rex_fa_iconpicker::getFamilyLabel($style['family']),
            ];
        }

        return [
            'variant' => $package->getVariant(),
            'version' => $package->getVersion(),
            'subset' => $package->getSubset(),
            'styles' => $result,
            'families' => array_values($families),
            'classTokens' => rex_fa_iconpicker::getStyleClassTokens(),
        ];
    }

    /**
     * search icons (paged)
     *
     * @param rex_fa_package $package
     * @return array
     * @throws rex_sql_exception
     */
    private function search(rex_fa_package $package): array {
        [$where, $params] = $package->getWhere('icons');
        $params[':family'] = rex_request('preview-family', 'string', 'classic');
        $params[':style'] = rex_request('preview-style', 'string', 'regular');

        $conditions = [$where, 'icons.family = :family', 'icons.style = :style'];

        $userSearch = trim(rex_request("icon-search", "string", ""));

        if($userSearch != "") {
            $params[':search'] = "%".addcslashes(preg_replace('@^fa-@', '', $userSearch), '%_')."%";
            $conditions[] = "(icons.`name` LIKE :search OR icons.`label` LIKE :search OR icons.`code` LIKE :search OR icons.searchterms LIKE :search)";
        }

        $iconsCondition = $this->getIconsCondition($params, 'icons.`name`');

        if(!is_null($iconsCondition)) {
            $conditions[] = $iconsCondition;
        }

        $whereSql = implode(' AND ', $conditions);

        $rows = max(1, rex_request('rows', "int", 6));
        $cols = max(1, rex_request('columns', "int", 5));
        $offset = max(0, rex_request('offset', "int", 0));
        $iconPage = max(0, rex_request('icon-page', "int", 0));

        $offsetCalculated = max(0, ($iconPage - $offset) * $rows * $cols);
        $limit = $rows * $cols * ($offset > 0 ? ($iconPage == 0 ? 1 : 2) * $offset + 1 : 1);

        $sortBy = rex_request('sort-by', "string", 'name');
        $sortBy = (in_array($sortBy, self::SORT_FIELDS, true) ? $sortBy : 'name');
        $sortDirection = (strtolower(rex_request('sort-direction', "string", 'asc')) == 'desc' ? 'DESC' : 'ASC');

        $countIcons = rex_sql::factory()->getArray("
            SELECT COUNT(*) AS cnt
            FROM ".rex::getTable('fa_icons')." icons
            WHERE $whereSql
        ", $params);

        $icons = rex_sql::factory()->getArray("
            SELECT
                icons.id,
                icons.`name`,
                icons.code,
                icons.label,
                icons.searchterms,
                SHA1(icons.svg) AS `svg-hash`,
                (SELECT
                    GROUP_CONCAT(CONCAT(other_icons.family, '/', other_icons.style) SEPARATOR ',')
                 FROM
                    ".rex::getTable('fa_icons')." other_icons
                 WHERE
                    other_icons.`name` = icons.`name` AND
                    other_icons.variant = icons.variant AND
                    other_icons.version = icons.version AND
                    other_icons.subset <=> icons.subset
                ) AS allstyles
            FROM
                ".rex::getTable('fa_icons')." icons
            WHERE
                $whereSql
            ORDER BY
                icons.`$sortBy` $sortDirection, icons.`name` ASC
            LIMIT $offsetCalculated, $limit
        ", $params);

        return [
            'iconCount' => (int)($countIcons[0]['cnt'] ?? 0),
            'icons' => $icons,
            'page' => $iconPage,
            'classes' => rex_fa_iconpicker::getStyleClasses($params[':family'], $params[':style'], $package->getVersion()),
        ];
    }

    /**
     * @param array $data
     * @param string $status
     * @return never
     */
    private function sendJson(array $data, string $status = rex_response::HTTP_OK) {
        rex_response::cleanOutputBuffers();
        rex_response::setStatus($status);
        rex_response::sendJson($data);
        exit();
    }
}
