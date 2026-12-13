#!/bin/sh
set -eu
# Dedicated branch. Never deploy this against the existing V2 service or database.
if [ "$(printenv APP_ENV)" != business-development ] || [ "$(printenv DB_DATABASE)" != pebisnis_business_dev ] || [ "$(printenv BUSINESS_ADMIN_ENABLED)" != 1 ] || [ -z "$(printenv APP_KEY)" ] || [ -z "$(printenv BUSINESS_ADMIN_EMAIL)" ] || [ -z "$(printenv BUSINESS_ADMIN_PASSWORD_HASH)" ] || [ -z "$(printenv DB_HOST)" ] || [ -z "$(printenv DB_PASSWORD)" ] || [ "$(printenv DB_USERNAME)" != bp_web ]; then
 echo 'BUSINESS isolated runtime configuration required; startup refused.' >&2; exit 1
fi
if [ "$(printenv V2_LIVE_IBU)" = 1 ] || [ "$(printenv V2_BUATQRIS_TEST_ENABLED)" = 1 ] || [ -n "$(printenv V2_NEW_BOT_IDS)" ]; then
 echo 'Legacy bot/payment configuration forbidden.' >&2; exit 1
fi
if [ "$(printenv BUSINESS_SEND_LIVE)" != 0 ] || [ "$(printenv BUSINESS_PAYMENT_LIVE)" != 0 ] || [ "$(printenv APP_DEBUG)" != false ] || [ -z "$(printenv BUSINESS_INSTANCE_ID)" ]; then
 echo 'Explicit LIVE OFF and dedicated instance marker required.' >&2; exit 1
fi
# Schema install and grant verification are separate, explicit future steps.
exec apache2-foreground
