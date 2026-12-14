<?php

/**
 * @author   Peter Schulze [p.schulze@bitshifters.de]
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

class rex_effect_font_awesome_path extends rex_effect_abstract
{
    public function execute()
    {
        $file = rex_path::basename($this->media->getMediaFilename());
        $cssFolder = rex_fa_iconpicker::getCssPath(false, true);

        // only css files of active package
        if(is_null($cssFolder) || !preg_match('@^[a-z0-9_\-\.]+\.css$@i', $file)) {
            $this->media->setMediaPath(null);
            return;
        }

        $this->media->setMediaPath($cssFolder.$file);
        $this->media->setHeader('Content-Type', 'text/css');
    }

    public function getName()
    {
        return rex_i18n::msg('fa_iconpicker_mm_dropdown_name');
    }
}

class rex_effect_font_awesome_fontsrc_path extends rex_effect_abstract
{
    public function execute()
    {
        $file = rex_path::basename($this->media->getMediaFilename());
        $fileEnding = strtolower((string)pathinfo($file, PATHINFO_EXTENSION));
        $contentTypes = [
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'eot' => 'application/vnd.ms-fontobject',
            'ttf' => 'font/ttf',
            'svg' => 'image/svg+xml',
        ];
        $cssFolder = rex_fa_iconpicker::getCssPath(false, true);

        if(is_null($cssFolder) || !isset($contentTypes[$fileEnding])) {
            $this->media->setMediaPath(null);
            return;
        }

        $basePath = preg_replace("@[\\\\/]css[\\\\/]?$@", DIRECTORY_SEPARATOR."webfonts".DIRECTORY_SEPARATOR, $cssFolder);

        $this->media->setMediaPath($basePath.$file);
        $this->media->setHeader('Content-Type', $contentTypes[$fileEnding]);
    }

    public function getName()
    {
        return rex_i18n::msg('fa_iconpicker_mm_fontsrc_dropdown_name');
    }
}
