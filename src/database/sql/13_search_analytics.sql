SELECT lower(trim(details->>'query')) AS query, count(*) AS requests,
       round(avg((details->>'took_ms')::numeric), 2) AS mean_ms
FROM restaurant_lab8.events
WHERE type='search'
GROUP BY lower(trim(details->>'query'))
ORDER BY requests DESC, query
LIMIT 10;

SELECT lower(trim(details->>'query')) AS query, count(*) AS requests
FROM restaurant_lab8.events
WHERE type='search' AND details->>'found'='0'
GROUP BY lower(trim(details->>'query'))
ORDER BY requests DESC, query
LIMIT 10;
