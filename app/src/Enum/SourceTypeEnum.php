<?php

declare(strict_types=1);

namespace App\Enum;

enum SourceTypeEnum: string
{
    case DouRss = 'dou_rss';
    case DjinniRss = 'djinni_rss';
    case RemotiveRss = 'remotive_rss';
}
