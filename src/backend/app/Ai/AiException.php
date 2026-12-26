<?php
declare(strict_types=1);
namespace App\Ai;
final class AiException extends \RuntimeException
{
    public function __construct(string $message,int $code=502,public bool $retryable=false,public float $retryAfter=0){parent::__construct($message,$code);}
}
