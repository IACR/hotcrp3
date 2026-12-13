<?php
// iacr/hmac.php -- HMAC authentication of requests between HotCRP and IACR's
// servers (iacr.org and the submit server), using a key both sides know.
//
// The key lives only on IACR's servers, in /var/www/util/hotcrp/hmac_key.php,
// as p_iacrcopyright.php does with copyright_db.php. The file needs just:
//
//     <?php
//     $api_key = "...";
//
// The older /var/www/util/hotcrp/hmac.php (the same key plus global functions)
// is left as it is for older HotCRP instances; this fork does not load it.
//
// Tests set $Opt["iacrHmacFile"] to test/iacr_hmac_key.php, a dummy key.

class IACR_Hmac {
    const KEY_FILE = "/var/www/util/hotcrp/hmac_key.php";

    /** @var ?string */
    static private $key;

    /** The shared key, loaded once. A missing file is a fatal error, so
     * nothing is ever signed or accepted without the real key.
     * @return string */
    static private function key() {
        if (self::$key === null) {
            $api_key = null;
            require($GLOBALS["Opt"]["iacrHmacFile"] ?? self::KEY_FILE);
            if (!is_string($api_key) || $api_key === "") {
                throw new Exception("IACR HMAC key file defines no \$api_key");
            }
            self::$key = $api_key;
        }
        return self::$key;
    }

    /** The signature of `$msg`: hex HMAC-SHA256 under the shared key.
     * @param string $msg
     * @return string */
    static function sign($msg) {
        return hash_hmac("sha256", $msg, self::key());
    }

    /** @param string $shortName
     * @param string $iacrType
     * @param int|string $year
     * @return string */
    static function conf_message($shortName, $iacrType, $year) {
        return "{$shortName}:{$iacrType}:{$year}";
    }

    /** @param string $venue
     * @param int|string $year
     * @param int|string $paperId
     * @param string $email
     * @param string $app
     * @param string $shortName
     * @return string */
    static function paper_message($venue, $year, $paperId, $email, $app, $shortName) {
        return "{$venue}:{$year}:{$paperId}:{$email}:{$app}:{$shortName}";
    }

    /** Authenticate a request from the submit server. `$data` is `$_GET` or
     * `$_POST`, with keys email, venue, year, paperId, app, shortName and
     * auth. On success, also records the email in the session.
     * @param array<string,mixed> $data
     * @return bool */
    static function is_authenticated($data) {
        if (empty($data["email"])
            || empty($data["venue"])
            || empty($data["year"])
            || empty($data["paperId"])
            || empty($data["auth"])
            || empty($data["app"])
            || empty($data["shortName"])) {
            return false;
        }
        session_start();
        session_name($data["shortName"]);
        $msg = self::paper_message($data["venue"], $data["year"], $data["paperId"],
                                   $data["email"], $data["app"], $data["shortName"]);
        if (hash_equals(self::sign($msg), $data["auth"])) {
            $_SESSION["email"] = $data["email"];
            return true;
        }
        return false;
    }
}
