<?php

class PaymentException extends RuntimeException
{
}

class StockException extends LogicException
{
}

function process(int $mode): string
{
    try {
        if ($mode === 1) {
            throw new PaymentException("paiement refusé");
        }

        throw new StockException("stock épuisé");
    } catch (PaymentException | StockException $error) {
        return $error->getMessage();
    }
}

echo process(1), "\n";
echo process(2), "\n";
