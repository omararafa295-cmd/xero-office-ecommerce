<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown by OrderService when an item in the cart has less stock
 * than the requested quantity. Carries the product's display name
 * so the controller can build the same user-facing message as
 * before.
 */
class OutOfStockException extends RuntimeException
{
    public function __construct(public readonly string $productName)
    {
        parent::__construct("Product '{$productName}' is out of stock in the requested quantity.");
    }
}
