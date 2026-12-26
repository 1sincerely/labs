<?php
declare(strict_types=1);
namespace App\Ai;
final class AiGuard
{
    public static function redact(string $text): string
    {
        foreach(['OPENAI_API_KEY','ANTHROPIC_API_KEY'] as $name){$key=getenv($name);if(is_string($key)&&$key!=='')$text=str_replace($key,'[key]',$text);}
        return preg_replace([
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu',
            '/Bearer\s+[^\s"<>]+/iu',
            '/\bsk-[a-zA-Z0-9_\-]{8,}\b/u',
            '/\b[a-f0-9]{32,}\b/iu',
            '/(?<![\pL\pN])(?:\+\d|[78])[\d ()\-]{8,}\d(?![\pL\pN])/u',
            '/(?<![\pL\pN_])(password|пароль|secret|api[_-]?key)\s*[:=]\s*["\']?[^\s"\'<>]+/iu'
        ],['[email]','Bearer [token]','[key]','[hex]','[phone]','$1=[secret]'],$text);
    }
    public static function safe(string $text,int $limit=4000): string{return mb_substr(str_replace('<','‹',self::redact($text)),0,$limit);}
}
