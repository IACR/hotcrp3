<?php
// test/iacr_hmac_key.php -- dummy stand-in for the HMAC key file
// /var/www/util/hotcrp/hmac_key.php, which exists only on IACR's servers. Loaded
// by IACR_Hmac (iacr/hmac.php) through $Opt["iacrHmacFile"] in
// test/options.php, so tests run anywhere and never use the real key.
$api_key = "hotcrp-test-not-a-real-key";
