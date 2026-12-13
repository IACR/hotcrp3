<?php
// test/options.php -- HotCRP conference options for test databases

global $Opt;
$Opt["dbName"] = "hotcrp_testdb";
$Opt["dbPassword"] = "m5LuaN23j26g";
$Opt["shortName"] = "Testconf I";
$Opt["longName"] = "Test Conference I";
$Opt["paperSite"] = "http://hotcrp.lcdf.org/test/";
$Opt["contactName"] = "Eddie Kohler";
$Opt["contactEmail"] = "ekohler@hotcrp.lcdf.org";
$Opt["sendEmail"] = false;
$Opt["debugShowSensitiveEmail"] = true;
$Opt["disablePrintEmail"] = true;
$Opt["emailFrom"] = "you@example.com";
$Opt["smartScoreCompare"] = true;
$Opt["timezone"] = "America/New_York";
$Opt["postfixEOL"] = "\n";
$Opt["contactdbDsn"] = "mysql://hotcrp_testdb:m5LuaN23j26g@localhost/hotcrp_testdb_cdb";
$Opt["obsoletePasswordInterval"] = 1;
$Opt["updatesSite"] = false;
// IACR: etc/iacrintrinsicoptions.json hides HotCRP's own "Final version" field
// (IACR collects final versions elsewhere). Upstream's tests exercise it, so
// restore its upstream behavior here, for tests only.
$Opt["intrinsicOptions"] = '[{"id": -1, "merge": true, "exists_if": "phase:final"}]';
// IACR: the real HMAC key file (/var/www/util/hotcrp/hmac_key.php) exists only on
// IACR's servers; tests use a dummy key (see iacr/hmac.php).
$Opt["iacrHmacFile"] = __DIR__ . "/iacr_hmac_key.php";
$Opt["include"][] = "?test/localoptions.php";
$Opt["hooks"]["send_mail"] = "MailChecker::send_hook";
$Opt["workLockfilePrefix"] = "test/var/work";
