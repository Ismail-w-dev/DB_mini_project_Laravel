SELECT count(*) AS row_count,
       encode(sha256(coalesce(string_agg(h, ''::bytea ORDER BY h), ''::bytea)), 'hex') AS digest
FROM (
    SELECT sha256(convert_to(ROW({fields})::text, 'UTF8')) AS h
    FROM {table}
) AS records
