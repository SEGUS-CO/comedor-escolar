-- ==================================================================
-- DEMO, step 2 of 2: name, colors, font, contact and messages of the demo school, so the people who try
-- it recognise their own school. Everything here can also be changed later in the application
-- (Settings → Identity and contact), where the LOGO is uploaded (it is a file, not SQL).
--
-- Values come from psql variables, so no school data has to live in this public repository:
--   psql "$DBMATE_DATABASE_URL" -X -v ON_ERROR_STOP=1 \
--        -v name='Colegio Ejemplo' -v short_name='CE' -v motto='Aprender juntos' \
--        -v primary='#0c1a40' -v accent='#00bac7' -v font=NUNITO \
--        -v phone='+57 300 000 0000' -v email='info@example.org' -v address='Calle 1 # 2-3, Ciudad' \
--        -v website='https://example.org' \
--        -v welcome='Bienvenidos al comedor escolar.' -v login_message='Demostración: datos ficticios.' \
--        -f db/demo/2-demo-identity.sql
-- Any variable left out keeps its current value. Run as the schema owner.
-- ==================================================================
\set ON_ERROR_STOP on

-- Missing variables become NULL markers (COALESCE below keeps the current value).
\if :{?name}
\else
    \set name ''
\endif
\if :{?short_name}
\else
    \set short_name ''
\endif
\if :{?motto}
\else
    \set motto ''
\endif
\if :{?primary}
\else
    \set primary ''
\endif
\if :{?accent}
\else
    \set accent ''
\endif
\if :{?font}
\else
    \set font ''
\endif
\if :{?phone}
\else
    \set phone ''
\endif
\if :{?email}
\else
    \set email ''
\endif
\if :{?address}
\else
    \set address ''
\endif
\if :{?website}
\else
    \set website ''
\endif
\if :{?welcome}
\else
    \set welcome ''
\endif
\if :{?login_message}
\else
    \set login_message ''
\endif

BEGIN;
SELECT set_config('app.user_login', 'demo-identity.sql', true) AS audit_login \gset

UPDATE schools SET
    name                = COALESCE(NULLIF(:'name', ''), name),
    short_name          = COALESCE(NULLIF(:'short_name', ''), short_name),
    motto               = COALESCE(NULLIF(:'motto', ''), motto),
    brand_primary_color = COALESCE(lower(NULLIF(:'primary', '')), brand_primary_color),
    brand_accent_color  = COALESCE(lower(NULLIF(:'accent', '')), brand_accent_color),
    brand_font          = COALESCE(upper(NULLIF(:'font', '')), brand_font),
    contact_phone       = COALESCE(NULLIF(:'phone', ''), contact_phone),
    contact_email       = COALESCE(lower(NULLIF(:'email', '')), contact_email),
    contact_address     = COALESCE(NULLIF(:'address', ''), contact_address),
    website_url         = COALESCE(NULLIF(:'website', ''), website_url),
    portal_welcome      = COALESCE(NULLIF(:'welcome', ''), portal_welcome),
    login_message       = COALESCE(NULLIF(:'login_message', ''), login_message),
    updated_at          = now()
WHERE code = 'DEMO' AND is_demo;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM schools WHERE code = 'DEMO' AND is_demo) THEN
        RAISE EXCEPTION 'There is no demo school (code DEMO). Run db/demo/1-load-demo-data.sql first.';
    END IF;
END $$;

SELECT code, name, short_name, motto, brand_primary_color AS primary, brand_accent_color AS accent, brand_font AS font,
       contact_phone AS phone, contact_email AS email, website_url AS website
FROM schools WHERE code = 'DEMO';
COMMIT;
