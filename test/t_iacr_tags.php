<?php
// t_iacr_tags.php -- HotCRP tests for IACR's fork: bot accounts may access
// `~~ai_` chair tags. Not part of upstream HotCRP.
//
// IACR's AI review service runs as a bot account (an unlisted PC member, not
// a chair) and records results as `~~ai_*` chair tags through the REST API.
// See TagInfo::TF_BOT in lib/tagger.php and the `IACR start` blocks in
// src/contact.php. Registered in test01 in test/testinfo.json.

class IACR_Tags_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_chair;
    /** @var Contact
     * @readonly */
    public $u_varghese;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->u_varghese = $conf->checked_user_by_email("varghese@ccrc.wustl.edu");
    }

    /** @return Contact */
    private function make_tag_bot() {
        $email = "tagbot@" . Contact::BOT_EMAIL_DOMAIN;
        $u = $this->conf->fresh_user_by_email($email);
        if (!$u) {
            $us = new UserStatus($this->conf->root_user());
            $u = $us->save_user((object) [
                "email" => $email, "bot" => true, "name" => "Tag Bot"
            ]);
            xassert(!!$u, $us->full_feedback_text());
        }
        xassert($u->is_bot());
        xassert(!$u->is_chairlike());
        return $u;
    }

    // A bot account (unlisted PC, not a chair) may read and write chair tags
    // whose names start with `~~ai_`, and no other chair tags.
    function test_bot_ai_chair_tags() {
        $bot = $this->make_tag_bot();
        $this->conf->qe("delete from PaperTag where tag like '~~ai\\_%' or tag='~~chaironly'");
        $this->conf->qe("delete from PaperConflict where contactId=?", $bot->contactId);

        // bot can add `~~ai_` tags through the API
        $jr = call_api("=tags", $bot, ["addtags" => "~~ai_score#3 ~~AI_Flag"], $this->conf->checked_paper_by_id(1));
        xassert_eqq($jr->ok, true);
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($p1->tag_value("~~ai_score"), 3.0);
        xassert_eqq($p1->tag_value("~~ai_flag"), 0.0);
        // and sees them in the response and in the paper's viewable tags
        xassert_str_contains(strtolower(json_encode($jr->tags)), "~~ai_score#3");
        xassert($bot->can_view_tag($p1, "~~ai_score"));
        xassert_str_contains(strtolower($p1->viewable_tags($bot)), "~~ai_score#3");
        xassert_str_contains(strtolower($p1->searchable_tags($bot)), "~~ai_score#3");
        xassert($bot->can_edit_tag($p1, "~~ai_score", 3.0, 4.0));
        xassert($bot->can_edit_tag_somewhere("~~ai_score"));

        // bot can't add or see other chair tags
        $jr = call_api("=tags", $bot, ["addtags" => "~~chaironly"], $p1);
        xassert_eqq($jr->ok, false);
        xassert_assign($this->u_chair, "paper,action,tag\n1,tag,~~chaironly\n");
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($p1->tag_value("~~chaironly"), 0.0);
        xassert(!$bot->can_view_tag($p1, "~~chaironly"));
        xassert_not_str_contains($p1->viewable_tags($bot), "~~chaironly");
        xassert_not_str_contains($p1->searchable_tags($bot), "~~chaironly");

        // ordinary PC members still can't see or set `~~ai_` tags
        xassert(!$this->u_varghese->can_view_tag($p1, "~~ai_score"));
        xassert_not_str_contains(strtolower($p1->viewable_tags($this->u_varghese)), "~~ai_");
        $jr = call_api("=tags", $this->u_varghese, ["addtags" => "~~ai_other"], $p1);
        xassert_eqq($jr->ok, false);
        // chairs still can
        xassert($this->u_chair->can_view_tag($p1, "~~ai_score"));
        xassert_str_contains(strtolower($p1->viewable_tags($this->u_chair)), "~~ai_score#3");

        // a token with only tag read scope can't write; tag:write suffices
        $bot->set_scope("tag:read");
        $jr = call_api("=tags", $bot, ["addtags" => "~~ai_score#5"], $p1);
        xassert_eqq($jr->ok, false);
        xassert($bot->can_view_tag($p1, "~~ai_score"));
        $bot->set_scope("tag:write");
        $jr = call_api("=tags", $bot, ["addtags" => "~~ai_score#5"], $p1);
        xassert_eqq($jr->ok, true);
        $bot->set_scope();
        xassert_eqq($this->conf->checked_paper_by_id(1)->tag_value("~~ai_score"), 5.0);

        // a conflicted bot can neither see nor set them
        $this->conf->qe("insert into PaperConflict set paperId=2, contactId=?, conflictType=?", $bot->contactId, Conflict::CT_DEFAULT);
        xassert_assign($this->u_chair, "paper,action,tag\n2,tag,~~ai_score#1\n");
        $p2 = $this->conf->checked_paper_by_id(2);
        xassert(!$bot->can_view_tag($p2, "~~ai_score"));
        xassert_not_str_contains(strtolower($p2->viewable_tags($bot)), "~~ai_");
        $jr = call_api("=tags", $bot, ["addtags" => "~~ai_score#2"], $p2);
        xassert_eqq($jr->ok, false);
        xassert_eqq($this->conf->checked_paper_by_id(2)->tag_value("~~ai_score"), 1.0);

        // bot can search on `~~ai_` tags; ordinary PC can't
        xassert_eqq((new PaperSearch($bot, "#~~ai_score"))->paper_ids(), [1]);
        xassert_eqq((new PaperSearch($bot, "#~~chaironly"))->paper_ids(), []);
        xassert_eqq((new PaperSearch($this->u_varghese, "#~~ai_score"))->paper_ids(), []);
        xassert_eqq((new PaperSearch($this->u_chair, "#~~ai_score"))->paper_ids(), [1, 2]);

        // as AICheck's pdf_check_tag does: set a value and remove a tag the
        // paper lacks, in one request
        $jr = call_api("=tags", $bot, ["addtags" => "~~ai_pages#7", "deltags" => "~~ai_over_page_limit"], $p1);
        xassert_eqq($jr->ok, true);
        $jr = call_api("=tags", $bot, ["addtags" => "~~ai_pages#9", "deltags" => "~~ai_over_page_limit"], $p1);
        xassert_eqq($jr->ok, true);
        xassert_eqq($this->conf->checked_paper_by_id(1)->tag_value("~~ai_pages"), 9.0);

        // bot can remove its tags
        $jr = call_api("=tags", $bot, ["deltags" => "~~ai_flag"], $p1);
        xassert_eqq($jr->ok, true);
        xassert_eqq($this->conf->checked_paper_by_id(1)->tag_value("~~ai_flag"), null);

        $this->conf->qe("delete from PaperTag where tag like '~~ai\\_%' or tag='~~chaironly'");
        $this->conf->qe("delete from PaperConflict where contactId=?", $bot->contactId);
        // later tests count PC members, so remove the bot
        $this->conf->qe("delete from ContactInfo where contactId=?", $bot->contactId);
        $this->conf->invalidate_caches("users", "pc");
    }
}
