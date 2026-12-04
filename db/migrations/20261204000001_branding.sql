-- migrate:up
-- ==================================================================
-- School branding and contact (2026-12-04). Settings tab "Identity and contact" (permission schools.manage).
--   1. Identity: short name, motto, logo, primary and accent colors, font.
--   2. QR stickers: where the school logo goes (NONE, CORNER, QR_CENTER).
--   3. Contact and messages shown to guardians and on the login page.
--   4. is_demo: marks a school whose data is fictitious (a banner says so; db/maintenance/wipe-demo.sql
--      refuses to run while any school is NOT a demo).
--   5. fn_public_branding(): the login page has no school context yet; this returns the branding (and
--      language) of the only active school, or nothing when there are several (then the platform brand).
-- Nothing here touches the money tables or functions.
-- ==================================================================

ALTER TABLE schools
    ADD COLUMN short_name          VARCHAR(40),
    ADD COLUMN motto               VARCHAR(150),
    ADD COLUMN logo_path           VARCHAR(255),
    ADD COLUMN brand_primary_color CHAR(7),
    ADD COLUMN brand_accent_color  CHAR(7),
    ADD COLUMN brand_font          VARCHAR(20)  NOT NULL DEFAULT 'FIGTREE',
    ADD COLUMN sticker_logo        VARCHAR(20)  NOT NULL DEFAULT 'QR_CENTER',
    ADD COLUMN contact_phone       VARCHAR(40),
    ADD COLUMN contact_email       VARCHAR(190),
    ADD COLUMN contact_address     VARCHAR(200),
    ADD COLUMN website_url         VARCHAR(200),
    ADD COLUMN portal_welcome      VARCHAR(500),
    ADD COLUMN login_message       VARCHAR(300),
    ADD COLUMN is_demo             BOOLEAN      NOT NULL DEFAULT false,
    ADD CONSTRAINT chk_schools_brand_primary_color CHECK (brand_primary_color ~ '^#[0-9a-f]{6}$'),
    ADD CONSTRAINT chk_schools_brand_accent_color  CHECK (brand_accent_color ~ '^#[0-9a-f]{6}$'),
    ADD CONSTRAINT chk_schools_brand_font          CHECK (brand_font IN ('FIGTREE', 'NUNITO', 'SYSTEM')),
    ADD CONSTRAINT chk_schools_sticker_logo        CHECK (sticker_logo IN ('NONE', 'CORNER', 'QR_CENTER')),
    ADD CONSTRAINT chk_schools_website_url         CHECK (website_url ~ '^https?://'),
    ADD CONSTRAINT chk_schools_logo_path           CHECK (logo_path ~ '^branding/[0-9]+/[A-Za-z0-9._-]+$');
COMMENT ON COLUMN schools.logo_path IS 'Path on the public disk (storage/app/public). The image is re-encoded as PNG on upload.';
COMMENT ON COLUMN schools.brand_primary_color IS 'Lowercase #rrggbb. The application derives the 50..900 shades; NULL = platform colors.';
COMMENT ON COLUMN schools.sticker_logo IS 'NONE, CORNER (next to the QR) or QR_CENTER (over the QR, printed with high error correction).';
COMMENT ON COLUMN schools.is_demo IS 'Fictitious data (demo/feedback). wipe-demo.sql only runs when every school is a demo.';

CREATE FUNCTION fn_public_branding()
RETURNS TABLE (name VARCHAR, short_name VARCHAR, motto VARCHAR, logo_path VARCHAR,
               brand_primary_color CHAR, brand_accent_color CHAR, brand_font VARCHAR,
               login_message VARCHAR, is_demo BOOLEAN, default_locale VARCHAR)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT s.name, s.short_name, s.motto, s.logo_path, s.brand_primary_color, s.brand_accent_color,
           s.brand_font, s.login_message, s.is_demo, s.default_locale
    FROM schools s
    WHERE s.active AND (SELECT count(*) FROM schools WHERE active) = 1
$$;
COMMENT ON FUNCTION fn_public_branding() IS 'Branding for pages without a school context (login). Only when exactly one school is active; public data only.';
REVOKE ALL ON FUNCTION fn_public_branding() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION fn_public_branding() TO comedor_app;


-- migrate:down
DROP FUNCTION fn_public_branding();
ALTER TABLE schools
    DROP CONSTRAINT chk_schools_logo_path, DROP CONSTRAINT chk_schools_website_url,
    DROP CONSTRAINT chk_schools_sticker_logo, DROP CONSTRAINT chk_schools_brand_font,
    DROP CONSTRAINT chk_schools_brand_accent_color, DROP CONSTRAINT chk_schools_brand_primary_color,
    DROP COLUMN is_demo, DROP COLUMN login_message, DROP COLUMN portal_welcome, DROP COLUMN website_url,
    DROP COLUMN contact_address, DROP COLUMN contact_email, DROP COLUMN contact_phone, DROP COLUMN sticker_logo,
    DROP COLUMN brand_font, DROP COLUMN brand_accent_color, DROP COLUMN brand_primary_color, DROP COLUMN logo_path,
    DROP COLUMN motto, DROP COLUMN short_name;
