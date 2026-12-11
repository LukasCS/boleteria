<?php

namespace App\Services;

/** Thrown when an order cannot be filled: not enough tickets left, or sales have ended. */
class SalesClosed extends \RuntimeException {}
