<?php

declare(strict_types=1);

namespace Arbeaute\Catalog;

/** Ce qui lance la reconstruction du site ; remplacé par un double dans les tests. */
interface WorkflowDispatcher
{
    /** @throws \RuntimeException quand le lancement est refusé */
    public function dispatch(): void;
}
