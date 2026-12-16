# Add a person directly, and a person's landing page

*Built 2026-12-15. Schema: `db/187_member_landing_page.sql` (applied to this host's `certstudy` database).*

## Add someone now — action `member_add`, log `member.add`

`POST /team/add.php`, from the "Add someone now" card on People → Invitations (`/team/invitations`).
The account exists at once and **no email is sent**.

| Field | Rule |
|---|---|
| `display_name` | required, up to 120 characters |
| `email` | required; what they sign in with; refused when it belongs to someone or has an invitation waiting (revoke it first) |
| `business_role` | user, dept_admin, super_admin — as an invitation |
| `department` | optional for a super-admin; required for a dept-admin, who adds only into a department they administer |
| `password` | the first password, `validate_password()` (12–72); the administrator gives it to the person; never logged |
| `landing_page` | optional, below |

The gate is the invitation's (`html/team/invitations/save.php`): an administrator; only a super-admin adds a
super-admin. What the person is given is what an accepted invitation gives (`apply_invitation_grants()`): the
business role and the department. Access to an application is still granted on that application's Access tab.
The person is created `active`, `email_verified_at` set. The approval request, when one is asked, carries
everything but the password. The action is not in the agents' registry: an agent does not set a person's password.

## Landing page — `members.landing_page`

Where sign-in takes a person who asked for nowhere in particular (no `?next=`).

- A **path of the operating system** (`/launcher`, `/team`), or the **address of an installed application**
  (`https://cidery.example.com`) — the host must be that of a registered, non-retired application.
- Set when adding a person directly, or under Details on their edit page (`member_update` takes `landing_page`;
  empty clears it). Shown on the person's page.
- `after_sign_in()` (`app/features/team/landing.php`) is called by the three places a sign-in completes
  (`html/login.php`, `html/login/2fa.php`, `html/auth/google/callback.php`). A destination that was asked for wins.
  An application's address becomes `/launch/<application id>`: the person arrives there signed in by the hand-off
  token, exactly as from the launcher — so anything after the host in the stored address is not carried into the
  application (the hand-off lands on the application's own first page). A landing page that no longer resolves
  (application retired or not active) falls back to `/`.
- The launch route decides, as always, whether the person may open the application; a landing page grants nothing.

## Proven

In process as member 1, rolled back: the input rules (path kept, `//`, `javascript:`, spaces and an unknown host
refused, an installed application's address kept), an address → its launch route, a person added directly is
active, verified, holds the role and administers the department, the first password verifies, sign-in with no
destination goes to the landing page, an asked destination wins, the team read carries the column, the column's
check refuses another scheme (18 checks). The handlers' refusals over JSON mode (`team/add.php`, `team/update.php`).
`tsc --noEmit` on `web/` is clean. **Owed:** the web build and restart (`web/scripts/deploy.sh`), and a click
through both screens once it is up.
