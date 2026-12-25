<?php

namespace App\Enums;

enum AdKind: string
{
    /** An image and a link of our own. No outside company is involved. */
    case Banner = 'banner';

    /** Code from an advertising network. It only ever runs in a sealed frame. */
    case Network = 'network';
}
