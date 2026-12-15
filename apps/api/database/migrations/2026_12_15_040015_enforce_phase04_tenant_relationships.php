<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE rate_cards ADD CONSTRAINT rate_cards_organisation_id_id_unique UNIQUE (organisation_id, id)');
        DB::statement('ALTER TABLE rate_cards ADD CONSTRAINT rate_cards_service_tenant_fk FOREIGN KEY (organisation_id, organisation_service_id) REFERENCES organisation_services (organisation_id, id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE quote_request_items ADD CONSTRAINT quote_items_variant_matches_item_fk FOREIGN KEY (inventory_item_id, inventory_variant_id) REFERENCES inventory_variants (inventory_item_id, id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE quote_request_items ADD CONSTRAINT quote_items_variant_requires_item_check CHECK (inventory_variant_id IS NULL OR inventory_item_id IS NOT NULL)');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_validate_quotation_rate_card_tenant() RETURNS trigger AS $$
            BEGIN
                IF NEW.rate_card_version_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1
                    FROM rate_card_versions version
                    JOIN rate_cards card ON card.id = version.rate_card_id
                    JOIN quotations quotation ON quotation.id = NEW.quotation_id
                    WHERE version.id = NEW.rate_card_version_id
                      AND card.organisation_id = quotation.provider_organisation_id
                ) THEN
                    RAISE EXCEPTION 'quotation rate card version belongs to another provider';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER quotation_rate_card_tenant_guard
                BEFORE INSERT OR UPDATE OF quotation_id, rate_card_version_id ON quotation_revisions
                FOR EACH ROW EXECUTE FUNCTION vanora_validate_quotation_rate_card_tenant();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS quotation_rate_card_tenant_guard ON quotation_revisions; DROP FUNCTION IF EXISTS vanora_validate_quotation_rate_card_tenant();');
        DB::statement('ALTER TABLE quote_request_items DROP CONSTRAINT IF EXISTS quote_items_variant_requires_item_check');
        DB::statement('ALTER TABLE quote_request_items DROP CONSTRAINT IF EXISTS quote_items_variant_matches_item_fk');
        DB::statement('ALTER TABLE rate_cards DROP CONSTRAINT IF EXISTS rate_cards_service_tenant_fk');
        DB::statement('ALTER TABLE rate_cards DROP CONSTRAINT IF EXISTS rate_cards_organisation_id_id_unique');
    }
};
