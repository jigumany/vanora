# Fictional Preston demonstration tenant

The optional Preston seeders create fictional, clearly labelled development fixtures. They must never be exposed on a live hostname or used as a real quote, rate promise, availability commitment, driver record or customer transaction. The seeders require `local`/`testing`, explicit `VANORA_SEED_OPERATIONAL_DEMO=true`, and configured local `.test` accounts. See [local demo access](local-demo-access.md) for account setup.

```sh
docker compose exec api php artisan db:seed --class=AccessControlSeeder
docker compose exec api php artisan db:seed --class=OperationalCatalogueSeeder
docker compose exec api php artisan db:seed --class=PrestonOperationsSeeder
docker compose exec api php artisan db:seed --class=PrestonQuotationSeeder
```

Set `VANORA_DEMO_OWNER_EMAIL` and unique owner/driver/customer passwords in the ignored root `.env`. Run the top-level `DatabaseSeeder` in the local API container; it provisions the accounts, assigns the owner to the existing fictional tenant without changing its creator, and then seeds operations and quotations. The seeders are idempotent and refuse to overwrite operator-managed reserved demo data. They create illustrative vehicles, services, radius/postcode coverage, fictional worker accounts, published illustrative rate versions and sample quotations. They do not approve the organisation or publish its website. There are no real contact details, live domain, business-specific photography or owner-approved pilot rates. Public fallback photography uses the same Pexels images referenced by the approved V12 prototype; confirm usage suitability and replace it with business-approved tenant media before any commercial launch.

Before a real pilot, create a separate tenant through the verified application workflow, obtain business and identity approvals, replace every fictional value, validate fleet and capacity data, agree pricing/payment/cancellation/insurance terms, approve privacy and accessibility content, test tenant domains and keep the demo slug unpublished.
