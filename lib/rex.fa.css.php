<?php
/**
 * CSS processing for Font Awesome packages
 *
 * - rewrites webfont urls to media manager urls WITHOUT domain (relative, starting with "index.php")
 * - creates a scoped copy of the package css for the REDAXO backend, so the package never collides with the
 *   Font Awesome version shipped by REDAXO (be_style uses FA 6 Free with global `.fa-*` classes)
 *
 * @author   Peter Schulze [p.schulze@bitshifters.de]
 */

class rex_fa_css
{
    /**
     * css class for the scope in the backend, icons are only rendered by the package within elements having this class
     */
    public const SCOPE_CLASS = 'rex-fa-scope';

    /**
     * file name of the scoped backend css (inside package css folder)
     */
    public const SCOPED_CSS = 'rex-fa-iconpicker-scoped.css';

    /**
     * prefix for renamed font families and keyframes in scoped css
     */
    public const SCOPE_PREFIX = 'rex-fa-ip';

    /**
     * process css files of package: rewrite font urls in frontend css, (re)create scoped backend css
     *
     * @param string $cssFolder absolute path to css folder of package (with trailing slash)
     * @param string $cssFile file name of main css file (all.min.css)
     * @return bool
     */
    public static function processPackage(string $cssFolder, string $cssFile): bool {
        $path = $cssFolder.$cssFile;

        if(!is_file($path)) {
            return false;
        }

        $css = rex_file::get($path);

        if($css === null) {
            return false;
        }

        $css = self::appendStyleFiles($cssFolder, $cssFile, $css);
        $css = self::rewriteFontUrls($css);

        if(!rex_file::put($path, $css)) {
            return false;
        }

        return rex_file::put($cssFolder.self::SCOPED_CSS, self::scope($css));
    }

    /**
     * append style css files that are not part of all(.min).css
     *
     * since FA 7 Pro, all.css only contains classic, duotone solid and brands; sharp, sharp duotone, duotone thin/light/regular
     * (and pro+ families) are shipped as separate files (sharp-solid.css, duotone-thin.css, ...). Without them these combinations
     * render with a wrong font and duotone icons are shown twice (missing position: absolute on ::before).
     * A file is appended if it references a webfont that is not referenced in the main css yet (idempotent).
     *
     * @param string $cssFolder
     * @param string $cssFile main css file (all.css or all.min.css)
     * @param string $css content of main css
     * @return string
     */
    public static function appendStyleFiles(string $cssFolder, string $cssFile, string $css): string {
        $min = (bool)preg_match('@\.min\.css$@i', $cssFile);
        $skip = '@^(all|fontawesome|svg|svg-with-js|v4-shims|v4-font-face|v5-font-face)(\.min)?\.css$@i';
        $files = glob($cssFolder.'*.css') ?: [];
        sort($files);

        // one file per style: prefer the flavor of the main css (min / not min), fallback to the other one (kits)
        $byStyle = [];

        foreach($files as $file) {
            $name = basename($file);

            if($name === $cssFile || $name === self::SCOPED_CSS || preg_match($skip, $name)) {
                continue;
            }

            $isMin = (bool)preg_match('@\.min\.css$@i', $name);
            $styleName = preg_replace('@(\.min)?\.css$@i', '', $name);

            if(!isset($byStyle[$styleName]) || $isMin === $min) {
                $byStyle[$styleName] = $file;
            }
        }

        foreach($byStyle as $file) {
            $name = basename($file);

            $content = rex_file::get($file);

            // only style files (with own webfonts)
            if($content === null || !preg_match_all('@url\(\s*["\']?\.\./webfonts/([a-z0-9_\-\.]+)@i', $content, $m)) {
                continue;
            }

            $missing = array_filter(array_unique($m[1]), static fn($font) => strpos($css, $font) === false);

            if(count($missing) === 0) {
                continue;
            }

            // strip license header (kept once at top of main css)
            $content = preg_replace('@^\s*/\*!.*?\*/\s*@s', '', $content);
            $css .= "\n/* rex-fa-iconpicker: ".$name." */\n".$content;
        }

        return $css;
    }

    /**
     * rewrite all webfont urls to relative media manager urls (starting with "index.php")
     * handles original package urls (../webfonts/...) and urls written by older addon versions (with domain)
     *
     * @param string $css
     * @return string
     */
    public static function rewriteFontUrls(string $css): string {
        $type = rex_fa_iconpicker::MM_TYPE_FONTS;

        return preg_replace_callback(
            '@url\(\s*(["\']?)(?:\.\./webfonts/|[^)"\']*?index\.php\?rex_media_type=[^&)"\']+&(?:amp;)?rex_media_file=)([a-z0-9_\-\.]+)([^)"\']*)\1\s*\)@i',
            static function($m) use ($type) {
                $suffix = $m[3];
                $fragment = '';

                // keep fragments like "#iefix" or "#fontawesome", drop query parts like "?v=4.7.0"
                if(($pos = strpos($suffix, '#')) !== false) {
                    $fragment = substr($suffix, $pos);
                }

                return 'url(index.php?rex_media_type='.$type.'&rex_media_file='.$m[2].$fragment.')';
            },
            $css
        );
    }

    /**
     * create scoped css: all selectors only match inside `.rex-fa-scope`, font families and keyframes are renamed
     *
     * @param string $css
     * @param string|null $scope
     * @return string
     */
    public static function scope(string $css, ?string $scope = null): string {
        $scope = $scope ?? '.'.self::SCOPE_CLASS;

        // rename font families (Font Awesome 5/6/7 Free/Pro/Brands/Duotone/Sharp..., v4 shim "FontAwesome")
        $css = preg_replace('@(["\'])(Font ?Awesome)@i', '$1'.self::SCOPE_PREFIX.' $2', $css);

        // collect keyframes for renaming
        preg_match_all('#@(?:-webkit-|-moz-|-o-)?keyframes\s+([a-z0-9_\-]+)#i', $css, $matches);
        $keyframes = array_unique($matches[1]);

        // keep leading license comment
        $header = '';

        if(preg_match('@^\s*(/\*!.*?\*/)@s', $css, $m)) {
            $header = $m[1]."\n";
        }

        return $header.self::scopeBlock($css, $scope, $keyframes);
    }

    /**
     * scope a block of css rules (recursive for @media, @supports, ...)
     *
     * @param string $css
     * @param string $scope
     * @param array $keyframes
     * @return string
     */
    private static function scopeBlock(string $css, string $scope, array $keyframes): string {
        $out = '';
        $length = strlen($css);
        $i = 0;

        while($i < $length) {
            // whitespace
            if(ctype_space($css[$i])) {
                $i++;
                continue;
            }

            // comments (dropped)
            if($css[$i] == '/' && ($css[$i + 1] ?? '') == '*') {
                $end = strpos($css, '*/', $i + 2);
                $i = ($end === false ? $length : $end + 2);
                continue;
            }

            // prelude until "{" or ";"
            $preludeEnd = self::findNext($css, $i, ['{', ';']);

            if($preludeEnd === null) {
                break;
            }

            $prelude = trim(substr($css, $i, $preludeEnd - $i));

            // statement at-rule (@charset, @import, ...)
            if($css[$preludeEnd] == ';') {
                $out .= $prelude.';';
                $i = $preludeEnd + 1;
                continue;
            }

            $blockEnd = self::findBlockEnd($css, $preludeEnd);
            $body = substr($css, $preludeEnd + 1, $blockEnd - $preludeEnd - 1);
            $i = $blockEnd + 1;

            if($prelude !== '' && $prelude[0] == '@') {
                $atName = strtolower(preg_replace('#^@([a-z\-]+).*$#is', '$1', $prelude));

                switch($atName) {
                    case 'media':
                    case 'supports':
                    case 'layer':
                    case 'container':
                    case 'document':
                        $out .= $prelude.'{'.self::scopeBlock($body, $scope, $keyframes).'}';
                        break;

                    case 'keyframes':
                    case '-webkit-keyframes':
                    case '-moz-keyframes':
                    case '-o-keyframes':
                        $out .= preg_replace('@^(\S+\s+)([a-z0-9_\-]+)@i', '$1'.self::SCOPE_PREFIX.'-$2', $prelude).'{'.$body.'}';
                        break;

                    default:
                        // @font-face, @property, @page, ...
                        $out .= $prelude.'{'.$body.'}';
                        break;
                }

                continue;
            }

            $selectors = array_map(
                static fn($selector) => self::scopeSelector($selector, $scope),
                self::splitSelectors($prelude)
            );

            $out .= implode(',', $selectors).'{'.self::renameAnimations($body, $keyframes).'}';
        }

        return $out;
    }

    /**
     * prefix a single selector with scope
     *
     * @param string $selector
     * @param string $scope
     * @return string
     */
    private static function scopeSelector(string $selector, string $scope): string {
        $selector = trim($selector);

        if(preg_match('@^(:root|:host|html|body)$@i', $selector)) {
            return $scope;
        }

        if(preg_match('@^(:root|:host|html|body)(\s+|(?=[.:\[#>~+]))(.+)$@is', $selector, $m)) {
            return $scope.' '.ltrim($m[3]);
        }

        return $scope.' '.$selector;
    }

    /**
     * rename animations in declarations (keyframes are renamed in scoped css)
     *
     * @param string $body
     * @param array $keyframes
     * @return string
     */
    private static function renameAnimations(string $body, array $keyframes): string {
        if(count($keyframes) == 0 || stripos($body, 'animation') === false) {
            return $body;
        }

        return preg_replace_callback('@(animation(?:-name)?\s*:)([^;}]*)@i', static function($m) use ($keyframes) {
            $value = $m[2];

            foreach($keyframes as $name) {
                $value = preg_replace('@(?<![\w\-])'.preg_quote($name, '@').'(?![\w\-])@', self::SCOPE_PREFIX.'-'.$name, $value);
            }

            return $m[1].$value;
        }, $body);
    }

    /**
     * split selector list by top level commas (respecting parentheses and strings, e.g. ":is(.fas,.far)")
     *
     * @param string $prelude
     * @return array
     */
    private static function splitSelectors(string $prelude): array {
        $parts = [];
        $depth = 0;
        $quote = null;
        $current = '';
        $length = strlen($prelude);

        for($i = 0; $i < $length; $i++) {
            $char = $prelude[$i];

            if($quote !== null) {
                $current .= $char;

                if($char == '\\') {
                    $current .= $prelude[++$i] ?? '';
                } elseif($char == $quote) {
                    $quote = null;
                }

                continue;
            }

            if($char == '"' || $char == "'") {
                $quote = $char;
            } elseif($char == '(' || $char == '[') {
                $depth++;
            } elseif($char == ')' || $char == ']') {
                $depth--;
            } elseif($char == ',' && $depth == 0) {
                $parts[] = $current;
                $current = '';
                continue;
            }

            $current .= $char;
        }

        if(trim($current) !== '') {
            $parts[] = $current;
        }

        return $parts;
    }

    /**
     * find next occurrence of one of the given chars outside of strings and comments
     *
     * @param string $css
     * @param int $offset
     * @param array $chars
     * @return int|null
     */
    private static function findNext(string $css, int $offset, array $chars): ?int {
        $length = strlen($css);
        $quote = null;

        for($i = $offset; $i < $length; $i++) {
            $char = $css[$i];

            if($quote !== null) {
                if($char == '\\') {
                    $i++;
                } elseif($char == $quote) {
                    $quote = null;
                }

                continue;
            }

            if($char == '"' || $char == "'") {
                $quote = $char;
            } elseif($char == '/' && ($css[$i + 1] ?? '') == '*') {
                $end = strpos($css, '*/', $i + 2);
                $i = ($end === false ? $length : $end + 1);
            } elseif(in_array($char, $chars, true)) {
                return $i;
            }
        }

        return null;
    }

    /**
     * find matching closing brace for opening brace at $openPos
     *
     * @param string $css
     * @param int $openPos
     * @return int
     */
    private static function findBlockEnd(string $css, int $openPos): int {
        $length = strlen($css);
        $depth = 0;
        $quote = null;

        for($i = $openPos; $i < $length; $i++) {
            $char = $css[$i];

            if($quote !== null) {
                if($char == '\\') {
                    $i++;
                } elseif($char == $quote) {
                    $quote = null;
                }

                continue;
            }

            if($char == '"' || $char == "'") {
                $quote = $char;
            } elseif($char == '/' && ($css[$i + 1] ?? '') == '*') {
                $end = strpos($css, '*/', $i + 2);
                $i = ($end === false ? $length : $end + 1);
            } elseif($char == '{') {
                $depth++;
            } elseif($char == '}') {
                $depth--;

                if($depth == 0) {
                    return $i;
                }
            }
        }

        return $length;
    }
}
