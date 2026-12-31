-- db/199 — the Help Desk with every grant (the owner, 2026-12-31).
--
-- Every new grant on any application also gives its grantee the Help Desk as Requester (role `user`), so the Helpdesk
-- button in every application's header (K31) is there for whoever was let into the application. The rule lives here, on
-- the table, so every way a grant is made — the Access tab, the installer, a script — follows it.
--
--   * The same grantee gets it: the person, the department, or the residents of the site.
--   * Not an agent: an agent's grant is its hire, and what it may do in the Help Desk is its own declaration.
--   * Nothing is given when the grantee already holds an unrevoked Help Desk grant, when the grant IS a Help Desk grant,
--     when no active Help Desk is installed, or when it no longer offers `user`.
--   * The Help Desk grant has no expiry and is not taken back when the other grant is revoked; it is revoked on the
--     Help Desk's own Access tab.
--   * It is logged as `application_access.grant` on the Help Desk, by the person who made the grant that caused it.
--   * It never stands in the way: if the Help Desk grant cannot be made, the grant that caused it is still saved and
--     a warning says why.
--
-- New grants only: nobody who held an application before this file is given anything by it.

CREATE OR REPLACE FUNCTION application_access_help_desk()
RETURNS trigger
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = public, pg_temp
AS $$
DECLARE hd bigint; given bigint; app_name text;
BEGIN
    IF NEW.revoked_at IS NOT NULL THEN
        RETURN NULL;
    END IF;
    SELECT id INTO hd FROM applications
     WHERE app_key = 'helpdesk' AND status = 'active' AND scope_kind = 'none';
    IF hd IS NULL OR NEW.application_id = hd THEN
        RETURN NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM application_roles
                    WHERE application_id = hd AND role_key = 'user' AND withdrawn_at IS NULL) THEN
        RETURN NULL;
    END IF;
    IF NEW.member_id IS NOT NULL
       AND (SELECT member_kind FROM members WHERE id = NEW.member_id) IS DISTINCT FROM 'human' THEN
        RETURN NULL;
    END IF;
    IF EXISTS (SELECT 1 FROM application_access h
                WHERE h.application_id = hd AND h.revoked_at IS NULL
                  AND h.member_id IS NOT DISTINCT FROM NEW.member_id
                  AND h.department_id IS NOT DISTINCT FROM NEW.department_id
                  AND h.resident_location_id IS NOT DISTINCT FROM NEW.resident_location_id) THEN
        RETURN NULL;
    END IF;

    BEGIN
        SELECT name INTO app_name FROM applications WHERE id = NEW.application_id;
        INSERT INTO application_access
            (application_id, member_id, department_id, resident_location_id, role_key, capability, granted_by, note)
        VALUES (hd, NEW.member_id, NEW.department_id, NEW.resident_location_id, 'user', 'write', NEW.granted_by,
                'Given with ' || COALESCE(app_name, 'an application') || ': every grant gives the Help Desk')
        RETURNING id INTO given;
        INSERT INTO application_access_roles (application_access_id, application_id, role_key)
        VALUES (given, hd, 'user');
        INSERT INTO activity_log (actor_member_id, source, action, entity_type, entity_id, after)
        VALUES (NEW.granted_by, 'cron', 'application_access.grant', 'application', hd,
                jsonb_build_object('application_access_id', given, 'member_id', NEW.member_id,
                                   'department_id', NEW.department_id, 'resident_location_id', NEW.resident_location_id,
                                   'role_key', 'user', 'roles', jsonb_build_array('user'), 'capability', 'write',
                                   'given_with', jsonb_build_object('application_id', NEW.application_id,
                                                                    'application_access_id', NEW.id)));
    EXCEPTION WHEN OTHERS THEN
        RAISE WARNING 'The Help Desk was not given with grant %: %', NEW.id, SQLERRM;
    END;
    RETURN NULL;
END$$;

REVOKE ALL ON FUNCTION application_access_help_desk() FROM PUBLIC;

DROP TRIGGER IF EXISTS application_access_help_desk ON application_access;
CREATE TRIGGER application_access_help_desk
    AFTER INSERT ON application_access
    FOR EACH ROW EXECUTE FUNCTION application_access_help_desk();
