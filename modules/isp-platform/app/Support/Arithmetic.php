<?php
namespace App\Support;

/**
 * Tiny safe arithmetic evaluator for custom KPI expressions ("revenue_today / active_sessions * 100").
 * Supports + - * / parentheses and named variables; no functions, no PHP evaluation.
 */
final class Arithmetic
{
    /** @param array<string,int|float> $vars */
    public static function evaluate(string $expression, array $vars): float
    {
        $tokens = preg_split('/\s+/', trim(preg_replace('/([+\-*\/()])/', ' $1 ', $expression))) ?: [];
        $tokens = array_values(array_filter($tokens, static fn($t) => $t !== ''));
        if ($tokens === []) { throw new \InvalidArgumentException('Empty expression.'); }
        $pos = 0;
        $peek = static function () use (&$tokens, &$pos) { return $tokens[$pos] ?? null; };
        $next = static function () use (&$tokens, &$pos) { return $tokens[$pos++] ?? null; };
        $parsePrimary = function () use (&$peek, &$next, &$parseExpr, $vars) {
            $t = $next();
            if ($t === '(') { $v = $parseExpr(); if ($next() !== ')') { throw new \InvalidArgumentException('Missing closing parenthesis.'); } return $v; }
            if ($t === '-') { return -$parsePrimary(); }
            if ($t === '+') { return $parsePrimary(); }
            if ($t === null) { throw new \InvalidArgumentException('Unexpected end of expression.'); }
            if (is_numeric($t)) { return (float)$t; }
            $key = strtolower($t);
            if (! array_key_exists($key, $vars)) { throw new \InvalidArgumentException('Unknown variable: '.$t); }
            return (float)$vars[$key];
        };
        $parseExpr = null; $parseTerm = null;
        $parseTerm = function () use (&$parsePrimary, &$peek, &$next, &$parseTerm) {
            $v = $parsePrimary();
            while (in_array($peek(), ['*', '/'], true)) { $op = $next(); $r = $parsePrimary(); if ($op === '/' && $r == 0.0) { $v = 0.0; } else { $v = $op === '*' ? $v * $r : $v / $r; } }
            return $v;
        };
        $parseExpr = function () use (&$parseTerm, &$peek, &$next, &$parseExpr) {
            $v = $parseTerm();
            while (in_array($peek(), ['+', '-'], true)) { $op = $next(); $r = $parseTerm(); $v = $op === '+' ? $v + $r : $v - $r; }
            return $v;
        };
        $result = $parseExpr();
        if ($peek() !== null) { throw new \InvalidArgumentException('Unexpected token: '.(string)$peek()); }
        return $result;
    }
}
