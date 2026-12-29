<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

/** Les deux personnes qui entrent dans l'administration, avec les mêmes droits. */
enum AdminAccount: string
{
    case Arzu = 'arzu';
    case Noe = 'noe';
}
