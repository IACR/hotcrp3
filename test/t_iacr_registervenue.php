<?php
// t_iacr_registervenue.php -- HotCRP tests for IACR's fork: the bot account
// and token that batch/iacr_register_venue.php gives AICheck. Not part of
// upstream HotCRP.

require_once(__DIR__ . "/../batch/iacr_register_venue.php");

class IACR_RegisterVenue_Tester {
    /** @var Conf
     * @readonly */
    public $conf;

    const BOT = "regbot@" . Contact::BOT_EMAIL_DOMAIN;

    /** @var ?int */
    private $pcrev_any;
    /** @var ?int */
    private $rev_open;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->pcrev_any = $conf->setting("pcrev_any");
        $this->rev_open = $conf->setting("rev_open");
    }

    private function restore_settings() {
        $this->conf->save_refresh_setting("pcrev_any", $this->pcrev_any);
        $this->conf->save_refresh_setting("rev_open", $this->rev_open);
    }

    /** @param array<string,string> $arg
     * @return IACRRegisterVenue_Batch */
    private function batch($arg = []) {
        return new IACRRegisterVenue_Batch($this->conf, $arg + [
            "bot" => self::BOT,
            "pcchair-email" => "chairs@example.org",
            "api-url" => "https://aicheck.example.org/api/1.0",
            "hotcrp-key" => "testconf"
        ]);
    }

    function test_bot_email_must_be_a_bot_address() {
        try {
            $this->batch(["bot" => "chair@_.com"]);
            xassert(false);
        } catch (CommandLineException $ex) {
            xassert_str_contains($ex->getMessage(), "@" . Contact::BOT_EMAIL_DOMAIN);
        }
    }

    function test_bot_created_once() {
        xassert(!$this->conf->fresh_user_by_email(self::BOT));
        $bb = $this->batch();
        $bot = $bb->ensure_bot();
        xassert($bot->is_bot());
        xassert_eqq($bot->email, self::BOT);
        xassert_eqq($bot->name(), IACRRegisterVenue_Batch::DEFAULT_BOT_NAME);
        // an unlisted PC member, not a chair
        xassert($bot->isPC);
        xassert(!$bot->is_chairlike());
        xassert(($bot->roles & Contact::ROLE_UNLISTEDPC) !== 0);

        $bot2 = $bb->ensure_bot();
        xassert_eqq($bot2->contactId, $bot->contactId);
    }

    function test_token_belongs_to_bot_with_limited_scope() {
        $bb = $this->batch();
        $bot = $bb->ensure_bot();
        $token = $bb->create_bot_token($bot);
        xassert($token->stored());
        xassert_eqq($token->contactId, $bot->contactId);
        xassert_eqq($token->data("scope"), IACRRegisterVenue_Batch::DEFAULT_SCOPE);
        xassert_eqq($token->data("note"), "IACR AICheck");

        $prow = $this->conf->checked_paper_by_id(1);
        $this->conf->qe("delete from PaperConflict where paperId=1 and contactId=?", $bot->contactId);

        // what AICheck does: read the paper, set `~~ai_*` tags, save its review
        $jr = call_api("paper", $token, [], $prow);
        xassert_eqq($jr->ok, true);
        $jr = call_api("=tags", $token, ["addtags" => "~~ai_regtest#1"], $prow);
        xassert_eqq($jr->ok, true);
        xassert_eqq($this->conf->checked_paper_by_id(1)->tag_value("~~ai_regtest"), 1.0);

        // while reviewing is open, a review needs no assignment if PC members
        // may review any paper (the bot is an unlisted PC member)
        $this->conf->save_refresh_setting("rev_open", 1);
        $this->conf->save_refresh_setting("pcrev_any", 1);
        $jr = call_api("=review", $token, ["OveMer" => "2", "ready" => "1"], $this->conf->checked_paper_by_id(1));
        xassert_eqq($jr->ok, true);
        $rrow = $this->conf->checked_paper_by_id(1)->review_by_user($bot);
        xassert(!!$rrow);
        xassert($rrow->is_bot());

        // but the token cannot do administrator things
        $jr = call_api("settings", $token, []);
        xassert_eqq($jr->ok, false);
        $jr = call_api("=assign", $token, TestQreq::post(["assignments" => "paper,action,user\n1,conflict,chair@_.com\n"]));
        xassert_eqq($jr->ok, false);

        $this->conf->qe("delete from Capability where salt=?", $token->salt);
        $this->conf->qe("delete from PaperReview where paperId=1 and contactId=?", $bot->contactId);
        $this->conf->qe("delete from PaperTag where paperId=1 and tag='~~ai_regtest'");
        $this->restore_settings();
    }

    function test_review_without_assignment_when_pc_may_not_review_any() {
        $bb = $this->batch();
        $bot = $bb->ensure_bot();
        $token = $bb->create_bot_token($bot);
        // otherwise the bot must be assigned a review first
        $this->conf->save_refresh_setting("rev_open", 1);
        $this->conf->save_refresh_setting("pcrev_any", null);
        $jr = call_api("=review", $token, ["OveMer" => "2", "ready" => "1"], $this->conf->checked_paper_by_id(2));
        xassert_eqq($jr->ok, false);
        $this->conf->qe("delete from Capability where salt=?", $token->salt);
        $this->restore_settings();
    }

    function test_cleanup() {
        // later tests count PC members, so remove the bot
        if (($bot = $this->conf->fresh_user_by_email(self::BOT))) {
            foreach (["Capability", "PaperConflict", "PaperReview"] as $table) {
                $this->conf->qe("delete from {$table} where contactId=?", $bot->contactId);
            }
            $this->conf->qe("delete from ContactInfo where contactId=?", $bot->contactId);
            $this->conf->invalidate_caches("users", "pc");
        }
    }
}
