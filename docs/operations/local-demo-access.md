# Local demo access

The local Preston tenant and all associated rates, workers, schedules, quotations and vehicles are synthetic. Its website is a draft preview and is not an offer of real transport services.

## URLs and accounts

| Purpose | URL | Account |
|---|---|---|
| Public Preston demonstration website | [http://mva.localhost:3000/](http://mva.localhost:3000/) | No sign-in required |
| API health | [http://localhost:8000/api/v1/health](http://localhost:8000/api/v1/health) | No sign-in required |
| Platform and organisation sign-in | [http://localhost:3000/login](http://localhost:3000/login) | `admin@vanora.test`, `owner@manwithavan.test`, `driver@manwithavan.test`, `customer@manwithavan.test` |
| Platform console | [http://localhost:3000/platform](http://localhost:3000/platform) | Platform administrator after MFA |
| Organisation workspace | [http://localhost:3000/app](http://localhost:3000/app) | Owner after MFA; select the Preston demonstration organisation |
| Customer bookings | [http://localhost:3000/bookings](http://localhost:3000/bookings) | Customer account |
| Mailpit | [http://localhost:8025/](http://localhost:8025/) | Local development mailbox |

Passwords are generated separately for the local accounts and stay in ignored environment files. Retrieve the administrator password from `VANORA_SUPER_ADMIN_PASSWORD` in `apps/api/.env`; retrieve the owner, driver and customer passwords from `VANORA_DEMO_OWNER_PASSWORD`, `VANORA_DEMO_DRIVER_PASSWORD` and `VANORA_DEMO_CUSTOMER_PASSWORD` in the root `.env`. The private working copy `LOCAL-DEMO-ACCESS.md` contains the same retrieval steps and is git-ignored. Do not copy credentials into source, screenshots, logs or tickets.

The development account seeders create only `.test` identities in explicitly enabled `local`/`testing` environments. They do not reset existing passwords. Use **Forgot password** at `/forgot-password` and retrieve the reset message from Mailpit to rotate an existing local password. Session revocation occurs through the normal password reset implementation.

## MFA

Platform administrators and active organisation owners must enroll TOTP before using privileged controls. After sign-in, open `/mfa`, scan the QR code with an authenticator app (or enter the one-time manual key), save each recovery code in a password manager, and confirm enrollment with the current six-digit code. The enrollment secret is displayed once and must not be shared. MFA recovery and reset controls are documented in [MFA and account recovery](mfa-and-account-recovery.md).

## Editing the demo website

Sign in as `owner@manwithavan.test`, complete MFA, open `/app`, select **Man with a Van — Preston & Lancashire (Demo)**, and use the website management workspace. Business settings, services, pages, SEO, opening hours, coverage, vehicles, drivers, pricing, preview and domain controls use the same tenant-scoped API as the rest of the application. Uploads remain private until scanned and approved. The public preview remains draft and no custom domain or production DNS is configured.

Use the local preview URL above to view the site. `localhost:3000` is the general account login; the branded homepage uses the exact tenant hostname `mva.localhost` so tenant resolution remains explicit. The hostname is supported by modern browsers without a hosts-file edit.

To verify all four local accounts through a real Chromium browser without changing passwords, MFA factors, roles or business data, run `docker compose -f compose.yaml -f compose.local-demo-browser.yaml run --rm local-demo-browser`. The smoke check reads credentials only from ignored local environment files, verifies that the administrator and owner reach their MFA gate, verifies the driver and customer workspaces, and signs out each browser session afterward. Authentication updates the normal last-login timestamp. Credential-free desktop and mobile website screenshots are saved under the ignored `verification-artifacts/local-demo/` directory.
