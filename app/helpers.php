<?php

if (! function_exists('clp')) {
    /** Chilean pesos as shown in Chile: $15.000. Zero reads "Free". */
    function clp(int $amount): string
    {
        return $amount === 0 ? 'Free' : '$'.number_format($amount, 0, ',', '.');
    }
}
