SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,
       COUNT(*) AS total,
       COUNT(*) FILTER (WHERE type='server_error') AS errors,
       ROUND(100.0*COUNT(*) FILTER (WHERE type='server_error')/COUNT(*),2) AS error_percent
FROM events
GROUP BY day
ORDER BY day;

SELECT type,COUNT(*) AS total
FROM events
GROUP BY type
ORDER BY total DESC,type;

SELECT u.name,u.role,COUNT(*) AS actions
FROM events e JOIN users u ON u.id=e.user_id
GROUP BY u.id,u.name,u.role
ORDER BY actions DESC,u.id
LIMIT 5;

SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,COUNT(*) AS total
FROM events
WHERE occurred_at>=CURRENT_TIMESTAMP-INTERVAL '14 days'
GROUP BY day
ORDER BY day;

SELECT category,COUNT(*) AS total,
       ROUND(100.0*COUNT(*)/SUM(COUNT(*)) OVER (),2) AS percent
FROM events
GROUP BY category
ORDER BY total DESC,category;

SELECT EXTRACT(HOUR FROM occurred_at AT TIME ZONE 'UTC')::integer AS hour,COUNT(*) AS total
FROM events
GROUP BY hour
ORDER BY total DESC,hour;

SELECT ip,date_trunc('hour',occurred_at AT TIME ZONE 'UTC') AS hour,COUNT(*) AS failures
FROM events
WHERE type='login_failed' AND ip IS NOT NULL
GROUP BY ip,hour
HAVING COUNT(*)>=5
ORDER BY failures DESC,hour;
