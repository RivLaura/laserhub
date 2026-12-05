<?php

namespace App\Actions\Experiences;

enum PhotoChangeType
{
    case Add;
    case Replace;
    case Delete;
    case Reorder;
    case AltText;
}
