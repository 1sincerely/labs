SELECT toDate(occurred_at) AS day,count() AS total,countIf(type='server_error') AS errors,round(100*errors/total,2) AS error_percent FROM events WHERE occurred_at >= now()-INTERVAL 30 DAY GROUP BY day ORDER BY day;

SELECT type,count() AS total FROM events GROUP BY type ORDER BY total DESC,type;

SELECT toDate(occurred_at) AS day,count() AS total FROM events WHERE occurred_at >= now()-INTERVAL 14 DAY GROUP BY day ORDER BY day;

SELECT user_name AS name,user_role AS role,count() AS actions FROM events WHERE user_id!=0 GROUP BY user_id,user_name,user_role ORDER BY actions DESC,name LIMIT 5;

SELECT category,count() AS total,round(100*total/(SELECT count() FROM events WHERE occurred_at >= now()-INTERVAL 7 DAY),1) AS percent FROM events WHERE occurred_at >= now()-INTERVAL 7 DAY GROUP BY category ORDER BY total DESC,category;

SELECT toHour(occurred_at) AS hour,count() AS total FROM events GROUP BY hour ORDER BY hour;

SELECT JSONExtractString(details,'query') AS query,count() AS searches,round(avg(JSONExtractFloat(details,'took_ms')),2) AS avg_ms,countIf(JSONExtractUInt(details,'found')=0) AS not_found FROM events WHERE type='search' GROUP BY query ORDER BY searches DESC,query LIMIT 10;

SELECT toDayOfWeek(occurred_at) AS weekday,count() AS total FROM events GROUP BY weekday ORDER BY weekday;

SELECT toDate(occurred_at) AS day,type,count() AS total FROM events WHERE type IN ('server_error','login_failed') GROUP BY day,type ORDER BY day,type;

SELECT JSONExtractString(details,'query') AS query,count() AS searches FROM events WHERE type='search' AND JSONExtractUInt(details,'found')=0 GROUP BY query ORDER BY searches DESC,query LIMIT 10;

SELECT ip,toStartOfHour(occurred_at) AS hour,count() AS failures FROM events WHERE type='login_failed' GROUP BY ip,hour HAVING failures>=10 ORDER BY failures DESC LIMIT 10;
