-- 198_member_landing_page.sql — where a person lands after signing in (2026-12-15; docs/build-specs/member-add-and-landing.md).
--
-- members.landing_page: the URL a person is taken to when they sign in with nowhere particular to go (no ?next=).
-- Either a path of the operating system ("/launcher", "/team") or the address of an installed application
-- ("https://cidery.example.com") — sign-in turns an application's address into its launch (the hand-off token), so
-- the person arrives there signed in. NULL = the usual first page. Set by an administrator on the person's page or
-- when adding them directly (html/team/add.php). Additive; no view changes (the team screens read it beside the view).
ALTER TABLE members ADD COLUMN IF NOT EXISTS landing_page text;
ALTER TABLE members DROP CONSTRAINT IF EXISTS members_landing_page_check;
ALTER TABLE members ADD CONSTRAINT members_landing_page_check
    CHECK (landing_page IS NULL OR (length(landing_page) BETWEEN 1 AND 500 AND landing_page ~ '^(/[^/]|/$|https?://)' AND landing_page !~ '[[:space:][:cntrl:]]'));
COMMENT ON COLUMN members.landing_page IS 'Where the person lands after sign-in when no destination was asked for: a path of the OS or an installed application''s address (launched with a hand-off). NULL = the default first page.';
