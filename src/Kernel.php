<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * The venue is in Agadir (NFR-12). DATETIME columns store wall-clock time without a zone, so every
     * PHP process must use the same zone, whatever the server's php.ini says; otherwise a hold written
     * as 18:10 could be read back as 17:10 and look expired.
     */
    public const TIMEZONE = 'Africa/Casablanca';

    public function boot(): void
    {
        date_default_timezone_set(self::TIMEZONE);

        parent::boot();
    }
}
