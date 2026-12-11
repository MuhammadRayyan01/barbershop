<?php
declare(strict_types=1);

/**
 * Shared PostgreSQL Full-Text Search (FTS) helpers.
 *
 * All expressions use the language-neutral 'simple' text search configuration
 * so mixed Indonesian and English names/descriptions match the GIN indexes in
 * sql/migrations/2026-11-24_postgres_full_text_search.sql and
 * sql/migrations/2026-12-11_additional_service_full_text_search.sql.
 */

if (!function_exists('ftsServiceVectorExpression')) {
    function ftsServiceVectorExpression(string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
        return "to_tsvector('simple', COALESCE({$prefix}service_name, '') || ' ' || COALESCE({$prefix}description, ''))";
    }
}

if (!function_exists('ftsAdditionalServiceVectorExpression')) {
    function ftsAdditionalServiceVectorExpression(string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
        return "to_tsvector('simple', COALESCE({$prefix}additional_service_name, ''))";
    }
}

if (!function_exists('ftsUserNameVectorExpression')) {
    function ftsUserNameVectorExpression(string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
        return "to_tsvector('simple', COALESCE({$prefix}full_name, ''))";
    }
}

if (!function_exists('ftsInvoiceCustomerVectorExpression')) {
    function ftsInvoiceCustomerVectorExpression(string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
        return "to_tsvector('simple', COALESCE({$prefix}customer_name, ''))";
    }
}

if (!function_exists('hasFtsWebsearchOperators')) {
    /**
     * Detect explicit websearch_to_tsquery syntax ("phrase", OR, -exclusion) so
     * prefix matching does not override boolean/exclusion semantics.
     */
    function hasFtsWebsearchOperators(string $query): bool
    {
        if (str_contains($query, '"')) {
            return true;
        }
        if (preg_match('/(?:^|\s)-\S/u', $query) === 1) {
            return true;
        }
        if (preg_match('/\sOR\s/u', $query) === 1) {
            return true;
        }
        return false;
    }
}

if (!function_exists('buildFtsPrefixQuery')) {
    /**
     * Build a safe PostgreSQL tsquery string with prefix matching (token1:* & token2:*)
     * that can utilize GIN indexes during partial-word / live search.
     */
    function buildFtsPrefixQuery(string $query): string
    {
        if ($query === '' || hasFtsWebsearchOperators($query)) {
            return '';
        }

        if (preg_match_all('/[\p{L}\p{N}]+/u', $query, $matches) < 1) {
            return '';
        }

        $tokens = [];
        foreach ($matches[0] as $rawToken) {
            $token = function_exists('mb_strtolower')
                ? mb_strtolower($rawToken, 'UTF-8')
                : strtolower($rawToken);
            if ($token === '' || isset($tokens[$token])) {
                continue;
            }
            $tokens[$token] = $token . ':*';
            if (count($tokens) >= 12) {
                break;
            }
        }

        return implode(' & ', $tokens);
    }
}

if (!function_exists('buildFtsMatchCondition')) {
    /**
     * Build a PostgreSQL FTS predicate combining websearch_to_tsquery with
     * GIN-indexed prefix matching for partial terms.
     *
     * Uses unique parameter names per call so native PDO prepared statements
     * (PDO::ATTR_EMULATE_PREPARES = false) work without parameter reuse errors.
     *
     * @param array<string, mixed> $params
     */
    function buildFtsMatchCondition(
        string $tsVectorExpr,
        string $paramPrefix,
        string $query,
        array &$params
    ): string {
        $webParam = $paramPrefix . '_web';
        $params[$webParam] = $query;
        $parts = ["{$tsVectorExpr} @@ websearch_to_tsquery('simple', :{$webParam})"];

        $prefixQuery = buildFtsPrefixQuery($query);
        if ($prefixQuery !== '') {
            $pfxParam = $paramPrefix . '_pfx';
            $params[$pfxParam] = $prefixQuery;
            $parts[] = "{$tsVectorExpr} @@ to_tsquery('simple', :{$pfxParam})";
        }

        return '(' . implode(' OR ', $parts) . ')';
    }
}

if (!function_exists('buildFtsRankExpression')) {
    /**
     * Build a PostgreSQL ts_rank expression for relevance sorting.
     *
     * @param array<string, mixed> $params
     */
    function buildFtsRankExpression(
        string $tsVectorExpr,
        string $paramPrefix,
        string $query,
        array &$params
    ): string {
        $webParam = $paramPrefix . '_rank_web';
        $params[$webParam] = $query;
        $webRank = "ts_rank({$tsVectorExpr}, websearch_to_tsquery('simple', :{$webParam}))";

        $prefixQuery = buildFtsPrefixQuery($query);
        if ($prefixQuery === '') {
            return $webRank;
        }

        $pfxParam = $paramPrefix . '_rank_pfx';
        $params[$pfxParam] = $prefixQuery;
        $pfxRank = "(ts_rank({$tsVectorExpr}, to_tsquery('simple', :{$pfxParam})) * 0.9)";

        return "GREATEST({$webRank}, {$pfxRank})";
    }
}

if (!function_exists('extractSearchNumericId')) {
    /**
     * Extract a positive integer ID from queries like "42", "#42", "PMN-42", "INV-42".
     *
     * @param array<int, string> $prefixes
     */
    function extractSearchNumericId(string $query, array $prefixes = []): ?int
    {
        $normalized = ltrim(trim($query), '#');
        foreach ($prefixes as $prefix) {
            if ($prefix !== '' && stripos($normalized, $prefix) === 0) {
                $normalized = substr($normalized, strlen($prefix));
                break;
            }
        }
        $normalized = trim($normalized);
        if ($normalized === '' || !ctype_digit($normalized)) {
            return null;
        }
        $id = filter_var($normalized, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id !== false ? (int) $id : null;
    }
}
