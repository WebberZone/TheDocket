<?php

namespace App\Support;

class SaveBookmarklet
{
    public static function make(string $saveUrl): string
    {
        $javascript = sprintf(
            "(function(){var u=%s+'?url='+encodeURIComponent(location.href)+'&title='+encodeURIComponent(document.title);"
            ."if(!window.open(u,'docket','width=440,height=420,menubar=no,toolbar=no')){location.href=u;}})();",
            json_encode($saveUrl, JSON_UNESCAPED_SLASHES)
        );

        return 'javascript:'.$javascript;
    }
}
