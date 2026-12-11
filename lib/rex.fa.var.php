<?php
/**
 * REX_FA_ICONPICKER[] - outputs <link> tag for css of active package (via media manager, url without domain)
 *
 * @author   Peter Schulze [p.schulze@bitshifters.de]
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

class rex_var_fa_iconpicker extends rex_var
{
    protected function getOutput()
    {
        // evaluated at runtime, so package changes do not require clearing the template cache
        return 'rex_fa_iconpicker::getCssLinkTag()';
    }
}
