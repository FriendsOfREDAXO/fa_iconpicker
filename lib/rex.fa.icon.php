<?php
/**
 * @date     22.02.2021 11:29
 * @author   Peter Schulze [p.schulze@bitshifters.de]
 */

class rex_fa_icon
{
    /**
     * @var array
     */
    private $data = [];

    /**
     * rex_fa_icon constructor.
     * @param array $data database row
     * @author Peter Schulze | p.schulze[at]bitshifters.de
     */
    public function __construct(array $data) {
        $this->data = $data;
    }

    /**
     * @return int
     */
    public function getID(): int {
        return (int)$this->data['id'];
    }

    /**
     * @return string
     */
    public function getName(): string {
        return (string)$this->data['name'];
    }

    /**
     * @return string
     */
    public function getCode(): string {
        return (string)$this->data['code'];
    }

    /**
     * @return string
     */
    public function getLabel(): string {
        return (string)$this->data['label'];
    }

    /**
     * @return string e.g. classic, duotone, sharp, sharp-duotone, brands
     */
    public function getFamily(): string {
        return (string)$this->data['family'];
    }

    /**
     * @return string e.g. thin, light, regular, solid
     */
    public function getStyle(): string {
        return (string)$this->data['style'];
    }

    /**
     * css classes for this icon, e.g. "fa-sharp fa-thin fa-house"
     *
     * @return string
     */
    public function getClasses(): string {
        return rex_fa_iconpicker::getStyleClasses($this->getFamily(), $this->getStyle(), $this->getVersion()).' fa-'.$this->getName();
    }

    /**
     * @return string
     */
    public function getVariant(): string {
        return (string)$this->data['variant'];
    }

    /**
     * @return string
     */
    public function getVersion(): string {
        return (string)$this->data['version'];
    }

    /**
     * @return array
     */
    public function getSearchTerms(): array {
        $terms = json_decode((string)$this->data['searchterms'], true);
        return (is_array($terms) ? $terms : []);
    }

    /**
     * @return int (timestamp)
     */
    public function getCreateDate(): int {
        return (int)strtotime((string)$this->data['createdate']);
    }

    /**
     * @return string
     */
    public function getCreateUser(): string {
        return (string)$this->data['createuser'];
    }

    /**
     * @return string
     */
    public function getSvg(): string {
        return (string)$this->data['svg'];
    }

    /**
     * get icon object by code
     *
     * @param string $code
     * @param string|null $family
     * @param string|null $style
     * @return rex_fa_icon|null
     * @throws rex_sql_exception
     */
    public static function getByCode(string $code, ?string $family = null, ?string $style = null): ?rex_fa_icon {
        return self::find('code', $code, $family, $style);
    }

    /**
     * get icon object by name (with or without "fa-" prefix)
     *
     * @param string $name
     * @param string|null $family
     * @param string|null $style
     * @return rex_fa_icon|null
     * @throws rex_sql_exception
     */
    public static function getByName(string $name, ?string $family = null, ?string $style = null): ?rex_fa_icon {
        return self::find('name', preg_replace('@^fa-@', '', $name), $family, $style);
    }

    /**
     * @param string $field
     * @param string $value
     * @param string|null $family
     * @param string|null $style
     * @return rex_fa_icon|null
     * @throws rex_sql_exception
     */
    private static function find(string $field, string $value, ?string $family, ?string $style): ?rex_fa_icon {
        $package = rex_fa_iconpicker::getActivePackage();

        if(is_null($package)) {
            return null;
        }

        [$where, $params] = $package->getWhere();
        $params[':value'] = $value;
        $where .= " AND `$field` = :value";

        if(!is_null($family)) {
            $where .= " AND family = :family";
            $params[':family'] = $family;
        }

        if(!is_null($style)) {
            $where .= " AND style = :style";
            $params[':style'] = $style;
        }

        $rows = rex_sql::factory()->getArray("
            SELECT * FROM ".rex::getTable('fa_icons')."
            WHERE $where
        ", $params);

        if(count($rows) == 0) {
            return null;
        }

        // prefer classic regular/solid
        usort($rows, static function($a, $b) {
            $sorted = rex_fa_iconpicker::sortStyles([
                ['family' => $a['family'], 'style' => $a['style'], 'row' => 'a'],
                ['family' => $b['family'], 'style' => $b['style'], 'row' => 'b'],
            ]);

            return ($sorted[0]['row'] == 'a' ? -1 : 1);
        });

        return new rex_fa_icon($rows[0]);
    }
}
