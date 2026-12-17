<?php
// t_iacr_options.php -- HotCRP tests for IACR's fork: IACR submission fields
// that chairs may not delete. Not part of upstream HotCRP.

class IACR_Options_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_chair;
    /** @var array{?int,?string} */
    private $saved_options;

    /** Option IDs these tests install; their values are removed on restore. */
    const TEST_OPTION_IDS = [
        PaperOption::IACR_COPYRIGHT_ID, PaperOption::IACR_PUBTYPE_ID,
        PaperOption::IACR_FORMER_DOI_ID, 3999,
        PaperOption::IACR_DESIGNATED_AUTHOR_ID,
        PaperOption::IACR_AI_DISCLOSURE_ID, PaperOption::IACR_AI_REVIEW_ID,
        PaperOption::IACR_SUBMISSIONURL_ID
    ];

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->saved_options = [$conf->setting("options"), $conf->setting_data("options")];
    }

    /** Restore the submission fields that were installed before these tests.
     * Unlike TestRunner::reset_options(), this leaves other testers' fields
     * (and their PaperOption rows and documents) alone, so no documents are
     * orphaned while still active. */
    private function restore_options() {
        $this->conf->qe("delete from PaperOption where optionId?a", self::TEST_OPTION_IDS);
        $this->conf->save_refresh_setting("options", $this->saved_options[0], $this->saved_options[1]);
        $this->conf->invalidate_caches("options");
    }

    function test_iacr_fields_cannot_be_deleted() {
        // install IACR fields as the instance-creation script would
        $this->conf->save_refresh_setting("options", 1, json_encode_db([
            ["id" => 1, "name" => "Calories", "type" => "numeric", "order" => 7, "display" => "rest"],
            ["id" => PaperOption::IACR_COPYRIGHT_ID, "name" => "IACR Copyright Agreement", "type" => "text", "order" => 8],
            ["id" => PaperOption::IACR_FORMER_DOI_ID, "name" => "Former DOI", "type" => "text", "order" => 9],
            ["id" => 3999, "name" => "Ordinary field", "type" => "text", "order" => 10],
            ["id" => PaperOption::IACR_AI_DISCLOSURE_ID, "name" => "AI disclosure", "type" => "text", "order" => 11],
            ["id" => PaperOption::IACR_AI_REVIEW_ID, "name" => "AI review", "type" => "text", "order" => 12]
        ]));
        $this->conf->invalidate_caches("options");

        // the settings form locks down IACR fields
        $sv = new SettingValues($this->u_chair);
        ob_start();
        $sv->print("options");
        $html = ob_get_clean();
        foreach ([PaperOption::IACR_COPYRIGHT_ID, PaperOption::IACR_FORMER_DOI_ID] as $id) {
            xassert_eqq(preg_match('/<div id="sf\/(\d+)\/edit" class="[^"]*\boption-' . $id . '\b[^"]*\biacroption\b/', $html, $m), 1);
            $ctr = $m[1];
            $p0 = strpos($html, "<div id=\"sf/{$ctr}/edit\"");
            $p1 = strpos($html, "<div id=\"sf/" . ($ctr + 1) . "/", $p0) ?: strlen($html);
            $edit = substr($html, $p0, $p1 - $p0);
            xassert_str_contains($edit, "IACR field");
            xassert_str_contains($edit, "This IACR field cannot be deleted.");
            xassert(!str_contains($edit, "js-settings-sf-move delete"));
        }
        xassert_eqq(preg_match('/<div id="sf\/\d+\/edit" class="[^"]*\boption-3999\b[^"]*\biacroption\b/', $html), 0);
        // the AI fields have no delete button
        foreach ([PaperOption::IACR_AI_DISCLOSURE_ID, PaperOption::IACR_AI_REVIEW_ID] as $id) {
            xassert_eqq(preg_match('/<div id="sf\/(\d+)\/edit" class="[^"]*\boption-' . $id . '\b/', $html, $m), 1);
            $ctr = $m[1];
            $p0 = strpos($html, "<div id=\"sf/{$ctr}/edit\"");
            $p1 = strpos($html, "<div id=\"sf/" . ($ctr + 1) . "/", $p0) ?: strlen($html);
            $edit = substr($html, $p0, $p1 - $p0);
            xassert_str_contains($edit, "This IACR field cannot be deleted.");
            xassert(!str_contains($edit, "js-settings-sf-move delete"));
        }

        foreach ([PaperOption::IACR_COPYRIGHT_ID, PaperOption::IACR_FORMER_DOI_ID,
                  PaperOption::IACR_AI_DISCLOSURE_ID, PaperOption::IACR_AI_REVIEW_ID] as $id) {
            xassert(PaperOption::is_iacr_undeletable_id($id));
            $sv = SettingValues::make_request($this->u_chair, [
                "has_sf" => 1,
                "sf/1/id" => (string) $id,
                "sf/1/delete" => "1"
            ]);
            xassert(!$sv->execute());
            xassert_str_contains($sv->full_feedback_text(), "This IACR field cannot be deleted");
            xassert(!!$this->conf->option_by_id($id));
        }

        // ordinary fields can still be deleted
        xassert(!PaperOption::is_iacr_undeletable_id(3999));
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "3999",
            "sf/1/delete" => "1"
        ]);
        xassert($sv->execute(), $sv->full_feedback_text());
        xassert_eqq($this->conf->option_by_id(3999), null);
        xassert(!!$this->conf->option_by_id(PaperOption::IACR_FORMER_DOI_ID));

        $this->restore_options();
    }

    function test_ai_fields_required_at_submission() {
        // the setup script may not mark them required; they are anyway
        $this->conf->save_refresh_setting("options", 1, json_encode_db([
            ["id" => PaperOption::IACR_AI_DISCLOSURE_ID, "name" => "AI disclosure", "type" => "text", "order" => 11],
            ["id" => PaperOption::IACR_AI_REVIEW_ID, "name" => "AI review", "type" => "text", "order" => 12, "required" => false]
        ]));
        $this->conf->invalidate_caches("options");
        $ids = [PaperOption::IACR_AI_DISCLOSURE_ID, PaperOption::IACR_AI_REVIEW_ID];
        foreach ($ids as $id) {
            xassert(PaperOption::is_iacr_submit_required_id($id));
            xassert_eqq($this->conf->checked_option_by_id($id)->required, PaperOption::REQ_SUBMIT);
        }
        xassert(!PaperOption::is_iacr_submit_required_id(PaperOption::IACR_FORMER_DOI_ID));

        // the settings form shows Required as fixed, with no menu
        $sv = new SettingValues($this->u_chair);
        ob_start();
        $sv->print("options");
        $html = ob_get_clean();
        foreach ($ids as $id) {
            xassert_eqq(preg_match('/<div id="sf\/(\d+)\/edit" class="[^"]*\boption-' . $id . '\b/', $html, $m), 1);
            $ctr = $m[1];
            $p0 = strpos($html, "<div id=\"sf/{$ctr}/edit\"");
            $p1 = strpos($html, "<div id=\"sf/" . ($ctr + 1) . "/", $p0) ?: strlen($html);
            $edit = substr($html, $p0, $p1 - $p0);
            xassert_str_contains($edit, "At submission (IACR field)");
            xassert(!str_contains($edit, "name=\"sf/{$ctr}/required\""));
        }

        // chairs cannot make them optional, but can still rename them
        foreach ($ids as $id) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_sf" => 1,
                "sf/1/id" => (string) $id,
                "sf/1/required" => "0"
            ]);
            xassert(!$sv->execute());
            xassert_str_contains($sv->full_feedback_text(), "This IACR field is always required at submission");
            xassert_eqq($this->conf->checked_option_by_id($id)->required, PaperOption::REQ_SUBMIT);
        }
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => (string) PaperOption::IACR_AI_DISCLOSURE_ID,
            "sf/1/name" => "Use of AI"
        ]);
        xassert($sv->execute(), $sv->full_feedback_text());
        xassert_eqq($this->conf->checked_option_by_id(PaperOption::IACR_AI_DISCLOSURE_ID)->name, "Use of AI");

        // a draft can be saved without them, but cannot be submitted
        // until both are filled in
        $dopt = $this->conf->checked_option_by_id(PaperOption::IACR_AI_DISCLOSURE_ID);
        $ropt = $this->conf->checked_option_by_id(PaperOption::IACR_AI_REVIEW_ID);
        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json((object) ["id" => 1, "status" => "draft"]);
        xassert(!$ps->has_error(), $ps->full_feedback_text());
        xassert($this->conf->checked_paper_by_id(1)->timeSubmitted <= 0);

        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json((object) [
            "id" => 1, "status" => "submitted", $dopt->json_key() => "None"
        ]);
        xassert($ps->has_problem());
        xassert_str_contains($ps->full_feedback_text(), "Entry required to complete submission");
        xassert($this->conf->checked_paper_by_id(1)->timeSubmitted <= 0);

        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json((object) [
            "id" => 1, "status" => "submitted",
            $dopt->json_key() => "None", $ropt->json_key() => "No"
        ]);
        xassert(!$ps->has_error(), $ps->full_feedback_text());
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($p1->option(PaperOption::IACR_AI_DISCLOSURE_ID)->data(), "None");
        xassert($p1->timeSubmitted > 0);

        $this->restore_options();
    }

    /** @param ?string $url
     * @return PaperStatus */
    private function save_submission_url($url) {
        $opt = $this->conf->checked_option_by_id(PaperOption::IACR_SUBMISSIONURL_ID);
        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json((object) ["id" => 1, $opt->json_key() => $url]);
        return $ps;
    }

    function test_submission_url_validation() {
        $this->conf->save_refresh_setting("options", 1, json_encode_db([
            ["id" => PaperOption::IACR_SUBMISSIONURL_ID, "name" => "Previous submission", "type" => "text", "order" => 8]
        ]));
        $this->conf->invalidate_caches("options");
        $opt = $this->conf->checked_option_by_id(PaperOption::IACR_SUBMISSIONURL_ID);
        xassert($opt instanceof IACRSubmissionURL_PaperOption);

        // a good URL saves, with surrounding whitespace removed
        $ps = $this->save_submission_url("  https://submit.iacr.org/tosc2025/paper/123 ");
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        $url = "https://submit.iacr.org/tosc2025/paper/123";
        xassert_eqq($this->conf->checked_paper_by_id(1)->option(PaperOption::IACR_SUBMISSIONURL_ID)->data(), $url);

        // other URLs are refused, and the old value is kept
        foreach (["http://submit.iacr.org/tosc2025/paper/123",
                  "https://submit.iacr.org/tosc2025/paper/12345",
                  "https://submit.iacr.org/tosc2025/paper/123/",
                  "https://submit.iacr.org/../paper/123",
                  "https://example.com/tosc2025/paper/123",
                  "https://submit.iacr.org/tosc2025/paper/123?x=1",
                  "submit.iacr.org/tosc2025/paper/123"] as $bad) {
            $ps = $this->save_submission_url($bad);
            xassert($ps->has_error(), $bad);
            xassert_str_contains($ps->full_feedback_text(), "The URL should have the form");
            xassert_eqq($this->conf->checked_paper_by_id(1)->option(PaperOption::IACR_SUBMISSIONURL_ID)->data(), $url);
        }

        // the field can be cleared
        $ps = $this->save_submission_url("");
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        xassert_eqq($this->conf->checked_paper_by_id(1)->option(PaperOption::IACR_SUBMISSIONURL_ID), null);

        $this->restore_options();
    }

    /** @param ?string $exists_if */
    private function install_former_doi_fields($exists_if) {
        $doi = ["id" => PaperOption::IACR_FORMER_DOI_ID, "name" => "Former DOI", "type" => "text", "order" => 9];
        if ($exists_if !== null) {
            $doi["exists_if"] = $exists_if;
        }
        $this->conf->save_refresh_setting("options", 1, json_encode_db([
            ["id" => 1, "name" => "Calories", "type" => "numeric", "order" => 7, "display" => "rest"],
            ["id" => PaperOption::IACR_PUBTYPE_ID, "name" => "Publication type", "type" => "dropdown", "order" => 8,
             "values" => ["Research", "SoK", "Corrigendum", "Addendum", "Preface"]],
            $doi
        ]));
        $this->conf->invalidate_caches("options");
    }

    /** @param string $pubtype
     * @param ?string $doi
     * @return PaperStatus */
    private function save_former_doi($pubtype, $doi) {
        $popt = $this->conf->checked_option_by_id(PaperOption::IACR_PUBTYPE_ID);
        $dopt = $this->conf->checked_option_by_id(PaperOption::IACR_FORMER_DOI_ID);
        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json((object) [
            "id" => 1, "status" => "submitted",
            $popt->json_key() => $pubtype, $dopt->json_key() => $doi
        ]);
        return $ps;
    }

    function test_former_doi_validation() {
        $this->install_former_doi_fields(null);
        $dopt = $this->conf->checked_option_by_id(PaperOption::IACR_FORMER_DOI_ID);
        xassert($dopt instanceof IACRFormerDOI_PaperOption);

        // other publication types need no DOI
        $ps = $this->save_former_doi("Research", null);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        xassert_eqq($this->conf->checked_paper_by_id(1)->option(PaperOption::IACR_PUBTYPE_ID)->value, 1);

        // Corrigendum and Addendum require a DOI; paper 1 is submitted, so
        // an incomplete save is refused
        $ps = $this->save_former_doi("Corrigendum", null);
        xassert($ps->has_error());
        xassert_str_contains($ps->full_feedback_text(), "Enter the DOI of the original paper");
        xassert_eqq($this->conf->checked_paper_by_id(1)->option(PaperOption::IACR_PUBTYPE_ID)->value, 1);

        // the DOI must start with "10."
        $ps = $this->save_former_doi("Addendum", "doi:10.1007/abc");
        xassert($ps->has_error());
        xassert_str_contains($ps->full_feedback_text(), "DOI must start with ‘10.’");
        xassert_eqq($this->conf->checked_paper_by_id(1)->option(PaperOption::IACR_PUBTYPE_ID)->value, 1);

        // a good DOI saves, with surrounding whitespace removed
        $ps = $this->save_former_doi("Corrigendum", "  10.1007/abc ");
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($p1->option(PaperOption::IACR_PUBTYPE_ID)->value, 3);
        xassert_eqq($p1->option(PaperOption::IACR_FORMER_DOI_ID)->data(), "10.1007/abc");
        xassert($p1->timeSubmitted > 0);

        // other publication types warn about a DOI, but save
        $ps = $this->save_former_doi("Research", "10.1007/abc");
        xassert(!$ps->has_error(), $ps->full_feedback_text());
        xassert_str_contains($ps->full_feedback_text(), "only used for a Corrigendum or Addendum");
        xassert_eqq($this->conf->checked_paper_by_id(1)->option(PaperOption::IACR_PUBTYPE_ID)->value, 1);

        $this->save_former_doi("Research", null);
        $this->restore_options();
    }

    function test_former_doi_condition() {
        // the condition recommended for IACR's setup script
        $cond = "opt3777:Corrigendum OR opt3777:Addendum";
        $this->install_former_doi_fields($cond);
        $dopt = $this->conf->checked_option_by_id(PaperOption::IACR_FORMER_DOI_ID);
        xassert_eqq($dopt->exists_condition(), $cond);

        $ps = $this->save_former_doi("Corrigendum", "10.1007/abc");
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        xassert($dopt->test_exists($this->conf->checked_paper_by_id(1)));
        $ps = $this->save_former_doi("Addendum", "");
        xassert_str_contains($ps->full_feedback_text(), "Enter the DOI of the original paper");

        // the form can show and hide the field as the type changes
        $sj = $dopt->exists_script_expression($this->conf->checked_paper_by_id(1));
        xassert(is_array($sj) || is_object($sj));

        // hidden field: no requirement, and no warning about the old value
        $ps = $this->save_former_doi("Research", null);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert(!$dopt->test_exists($p1));
        xassert_eqq($p1->option(PaperOption::IACR_FORMER_DOI_ID)->data(), "10.1007/abc");

        $this->save_former_doi("Research", "");
        $this->restore_options();
    }

    private function install_designated_author_field() {
        $this->conf->save_refresh_setting("options", 1, json_encode_db([
            ["id" => PaperOption::IACR_DESIGNATED_AUTHOR_ID, "name" => "Designated author", "type" => "designatedauthor", "order" => 8]
        ]));
        $this->conf->invalidate_caches("options");
    }

    /** @param list<array{string,string}> $authors
     * @return list<object> */
    private static function authors_json($authors) {
        return array_map(function ($a) {
            return (object) ["name" => $a[0], "email" => $a[1]];
        }, $authors);
    }

    /** Check a save of paper 1 without performing it, so its author list
     * (and author conflicts) stay as other tests expect.
     * @param ?list<array{string,string}> $authors
     * @return PaperStatus */
    private function check_designated_author($designated, $authors = null) {
        $opt = $this->conf->checked_option_by_id(PaperOption::IACR_DESIGNATED_AUTHOR_ID);
        $pj = (object) ["id" => 1, "status" => "submitted", $opt->json_key() => $designated];
        if ($authors !== null) {
            $pj->authors = self::authors_json($authors);
        }
        $ps = new PaperStatus($this->conf->root_user());
        $ps->prepare_save_paper_json($pj);
        $ps->abort_save();
        return $ps;
    }

    function test_designated_author() {
        $this->install_designated_author_field();
        $opt = $this->conf->checked_option_by_id(PaperOption::IACR_DESIGNATED_AUTHOR_ID);
        xassert($opt instanceof DesignatedAuthor_PaperOption);
        // it names an author, so it is hidden when the authors are
        xassert_eqq($opt->visibility(), PaperOption::VIS_AUTHOR);

        // paper 1's authors include "Deborah Estrin <estrin@USC.edu>";
        // the email is stored as the author list spells it
        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json((object) ["id" => 1, $opt->json_key() => "ESTRIN@usc.edu"]);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($p1->option(PaperOption::IACR_DESIGNATED_AUTHOR_ID)->data(), "estrin@USC.edu");
        $fr = new FieldRender(FieldRender::CFTEXT, $this->u_chair);
        $opt->render($fr, $p1->option(PaperOption::IACR_DESIGNATED_AUTHOR_ID));
        xassert_eqq($fr->value, "Deborah Estrin <estrin@USC.edu>");

        // JSON export gives email and name; the object form imports
        $pex = new PaperExport($this->u_chair);
        $j = $opt->value_export_json($p1->option(PaperOption::IACR_DESIGNATED_AUTHOR_ID), $pex);
        xassert_eqq($j->email, "estrin@USC.edu");
        xassert_eqq($j->name, "Deborah Estrin");
        $ps = $this->check_designated_author((object) ["email" => "van@ee.lbl.gov"]);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());

        // the edit form lists the authors, with the stored one selected
        $html = $opt->web_edit_html($p1, $this->u_chair);
        xassert_str_contains($html, "iacr-designated-author");
        xassert_str_contains($html, "Sally Floyd &lt;floyd@ee.lbl.gov&gt;");
        xassert(preg_match('/<option value="estrin@USC.edu" selected/', $html) === 1);

        // someone who isn't an author is refused on a submitted paper
        $ps = $this->check_designated_author("nobody@example.com");
        xassert($ps->has_error());
        xassert_str_contains($ps->full_feedback_text(), "must be one of the authors");

        // removing the designated author in the same save is caught, though
        // the designated-author field itself is unchanged
        $ps = $this->check_designated_author("estrin@USC.edu", [
            ["Puneet Sharma", "puneet@catarina.usc.edu"],
            ["Sally Floyd", "floyd@ee.lbl.gov"]
        ]);
        xassert($ps->has_error());
        xassert_str_contains($ps->full_feedback_text(), "must be one of the authors");
        $ps = new PaperStatus($this->conf->root_user());
        $ps->prepare_save_paper_json((object) ["id" => 1, "status" => "submitted",
            "authors" => self::authors_json([["Sally Floyd", "floyd@ee.lbl.gov"]])]);
        $ps->abort_save();
        xassert($ps->has_error());
        xassert_str_contains($ps->full_feedback_text(), "must be one of the authors");

        // reordering the authors is fine
        $ps = $this->check_designated_author("estrin@USC.edu", [
            ["Van Jacobson", "van@ee.lbl.gov"],
            ["Deborah Estrin", "estrin@USC.edu"],
            ["Puneet Sharma", "puneet@catarina.usc.edu"],
            ["Sally Floyd", "floyd@ee.lbl.gov"]
        ]);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());

        // the author must have a name (this email is not a known user, so
        // no name is filled in for it)
        $ps = $this->check_designated_author("nameless@example.org", [
            ["Puneet Sharma", "puneet@catarina.usc.edu"],
            ["", "nameless@example.org"]
        ]);
        xassert($ps->has_error());
        xassert_str_contains($ps->full_feedback_text(), "must have a name");

        // bad JSON is refused
        $ps = $this->check_designated_author(12);
        xassert($ps->has_error());

        // the paper was not changed by the checks above; clear the field
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq(count($p1->author_list()), 4);
        xassert_eqq($p1->option(PaperOption::IACR_DESIGNATED_AUTHOR_ID)->data(), "estrin@USC.edu");
        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json((object) ["id" => 1, $opt->json_key() => ""]);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        xassert(!$this->conf->checked_paper_by_id(1)->option_present(PaperOption::IACR_DESIGNATED_AUTHOR_ID));
        $this->restore_options();
    }

    function test_designated_author_settings() {
        // chairs add the field from the "Add submission field" menu
        $jr = Settings_API::submissionfieldlibrary($this->u_chair, TestQreq::get());
        $found = array_values(array_filter($jr->content["samples"], function ($s) {
            return ($s->type ?? null) === "designatedauthor";
        }));
        xassert_eqq(count($found), 1);
        xassert_eqq($found[0]->legend, "Designated author");
        xassert_str_contains($found[0]->sf_view_html, "iacr-designated-author");
        xassert_str_contains($found[0]->sf_edit_html, "value=\"nonblind\" selected");

        // a new designated-author field takes the fixed IACR ID when free
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "new",
            "sf/1/name" => "Designated author",
            "sf/1/order" => 100,
            "sf/1/type" => "designatedauthor"
        ]);
        xassert($sv->execute(), $sv->full_feedback_text());
        $opt = $this->conf->option_by_id(PaperOption::IACR_DESIGNATED_AUTHOR_ID);
        xassert($opt instanceof DesignatedAuthor_PaperOption);
        xassert_eqq($opt->name, "Designated author");
        xassert_eqq($opt->visibility(), PaperOption::VIS_AUTHOR);

        // the settings page shows it as an ordinary field, so chairs can
        // set Required, Visibility and Display
        $sv = new SettingValues($this->u_chair);
        ob_start();
        $sv->print("options");
        $html = ob_get_clean();
        xassert_eqq(preg_match('/<div id="sf\/\d+\/edit" class="[^"]*\boption-' . PaperOption::IACR_DESIGNATED_AUTHOR_ID . '\b/', $html), 1);
        xassert_eqq(preg_match('/<div id="sf\/\d+\/edit" class="[^"]*\boption-' . PaperOption::IACR_DESIGNATED_AUTHOR_ID . '\b[^"]*\biacroption\b/', $html), 0);

        // external systems depend on its ID, so it cannot be deleted...
        xassert(PaperOption::is_iacr_undeletable_id(PaperOption::IACR_DESIGNATED_AUTHOR_ID));
        preg_match('/<div id="sf\/(\d+)\/edit" class="[^"]*\boption-' . PaperOption::IACR_DESIGNATED_AUTHOR_ID . '\b/', $html, $m);
        $p0 = strpos($html, "<div id=\"sf/{$m[1]}/edit\"");
        $p1 = strpos($html, "<div id=\"sf/" . ($m[1] + 1) . "/", $p0) ?: strlen($html);
        $edit = substr($html, $p0, $p1 - $p0);
        xassert_str_contains($edit, "This IACR field cannot be deleted.");
        xassert(!str_contains($edit, "js-settings-sf-move delete"));
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => (string) PaperOption::IACR_DESIGNATED_AUTHOR_ID,
            "sf/1/delete" => "1"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "This IACR field cannot be deleted");
        xassert(!!$this->conf->option_by_id(PaperOption::IACR_DESIGNATED_AUTHOR_ID));

        // ...but it can be renamed
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => (string) PaperOption::IACR_DESIGNATED_AUTHOR_ID,
            "sf/1/name" => "Presenting author"
        ]);
        xassert($sv->execute(), $sv->full_feedback_text());
        xassert_eqq($this->conf->option_by_id(PaperOption::IACR_DESIGNATED_AUTHOR_ID)->name, "Presenting author");

        // a second one gets an ordinary ID
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "new",
            "sf/1/name" => "Second designated author",
            "sf/1/order" => 101,
            "sf/1/type" => "designatedauthor"
        ]);
        xassert($sv->execute(), $sv->full_feedback_text());
        $opts = $this->conf->find_all_fields("Second designated author");
        xassert_eqq(count($opts), 1);
        xassert($opts[0] instanceof DesignatedAuthor_PaperOption);
        xassert_neqq($opts[0]->id, PaperOption::IACR_DESIGNATED_AUTHOR_ID);
        $this->conf->qe("delete from PaperOption where optionId=?", $opts[0]->id);
        $this->restore_options();

        // ordinary new fields don't take the designated-author ID
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "new",
            "sf/1/name" => "Plain text",
            "sf/1/order" => 100,
            "sf/1/type" => "text"
        ]);
        xassert($sv->execute(), $sv->full_feedback_text());
        $opts = $this->conf->find_all_fields("Plain text");
        xassert_eqq(count($opts), 1);
        xassert_neqq($opts[0]->id, PaperOption::IACR_DESIGNATED_AUTHOR_ID);
        $this->conf->qe("delete from PaperOption where optionId=?", $opts[0]->id);
        $this->restore_options();
    }
}
