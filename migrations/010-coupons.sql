-- Coupons: a kind of memory of their own (App\Domain\Memory\Kind says the same; a test checks they
-- agree). A coupon's barcode, when given, is text, not empty, with its format; the least to spend a
-- whole number, 0 or more; whether only the paper one is accepted true or false; the day it was used
-- a day that exists, as YYYY-MM-DD. Its other properties take anything. The rules of the other kinds
-- are those of 003-memory-store.sql, unchanged, so the rows already kept need no check.
CREATE OR REPLACE FUNCTION brain_properties_valid(kind text, properties jsonb) RETURNS boolean
    LANGUAGE sql IMMUTABLE AS $$
    -- coalesce: a property missing makes its comparison null, and a CHECK lets null through
    SELECT coalesce(jsonb_typeof(properties) = 'object'
        AND kind IN ('note', 'topic', 'context', 'place', 'activity', 'mail', 'person', 'organization',
            'contract', 'coupon')
        AND (
            kind <> 'activity'
            OR (
                jsonb_typeof(properties -> 'sport') = 'string'
                AND btrim(properties ->> 'sport') <> ''
                AND NOT EXISTS (
                    SELECT 1 FROM jsonb_each(properties) AS p(name, value)
                    WHERE p.name <> 'sport' AND (
                        p.name NOT IN ('distance_m', 'elapsed_s', 'moving_s', 'elevation_gain_m',
                            'elevation_loss_m', 'avg_speed_mps', 'max_speed_mps', 'avg_hr', 'max_hr', 'calories')
                        OR jsonb_typeof(p.value) <> 'number'
                        OR (p.value)::numeric < 0
                    )
                )
            )
        )
        AND (
            kind <> 'person'
            OR (
                (
                    NOT properties ? 'birthday'
                    OR (
                        jsonb_typeof(properties -> 'birthday') = 'string'
                        -- CASE, not AND: SQL may evaluate AND's sides in any order, and the cast
                        -- must only see two digits
                        AND CASE WHEN (properties ->> 'birthday') ~ '^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$'
                            THEN substr(properties ->> 'birthday', 4, 2)::int <= CASE substr(properties ->> 'birthday', 1, 2)
                                WHEN '02' THEN 29 WHEN '04' THEN 30 WHEN '06' THEN 30 WHEN '09' THEN 30 WHEN '11' THEN 30
                                ELSE 31 END
                            ELSE false END
                    )
                )
                AND (
                    NOT properties ? 'birth_year'
                    OR (
                        jsonb_typeof(properties -> 'birth_year') = 'number'
                        AND CASE WHEN (properties ->> 'birth_year') ~ '^\d+$'
                            THEN (properties ->> 'birth_year')::numeric >= 1900
                            ELSE false END
                    )
                )
            )
        )
        AND (
            kind <> 'contract'
            OR NOT properties ? 'number'
            OR (
                jsonb_typeof(properties -> 'number') = 'string'
                AND btrim(properties ->> 'number') <> ''
            )
        )
        AND (
            kind <> 'coupon'
            OR (
                (properties ? 'barcode') = (properties ? 'barcode_format')
                AND (
                    NOT properties ? 'barcode'
                    OR (
                        jsonb_typeof(properties -> 'barcode') = 'string'
                        AND btrim(properties ->> 'barcode') <> ''
                        AND jsonb_typeof(properties -> 'barcode_format') = 'string'
                        AND properties ->> 'barcode_format' IN ('code128', 'ean13', 'qr')
                    )
                )
                AND (
                    NOT properties ? 'minimum_spend'
                    OR (
                        jsonb_typeof(properties -> 'minimum_spend') = 'number'
                        AND (properties ->> 'minimum_spend') ~ '^\d+$'
                    )
                )
                AND (NOT properties ? 'paper_only' OR jsonb_typeof(properties -> 'paper_only') = 'boolean')
                AND (
                    NOT properties ? 'used_on'
                    OR (
                        jsonb_typeof(properties -> 'used_on') = 'string'
                        -- CASE, as for a birthday: only a day that looks like one is read as numbers
                        AND CASE WHEN (properties ->> 'used_on') ~ '^[1-9]\d{3}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$'
                            THEN substr(properties ->> 'used_on', 9, 2)::int <= extract(day FROM
                                make_date(substr(properties ->> 'used_on', 1, 4)::int,
                                    substr(properties ->> 'used_on', 6, 2)::int, 1) + interval '1 month - 1 day')
                            ELSE false END
                    )
                )
            )
        ), false)
$$;

ALTER TABLE filter_rules DROP CONSTRAINT filter_rules_kind_check;
ALTER TABLE filter_rules ADD CONSTRAINT filter_rules_kind_check CHECK (kind IN ('note', 'topic', 'context', 'place',
    'activity', 'mail', 'person', 'organization', 'contract', 'coupon'));
