<?php
// t_iacr_pdfwebhook.php -- HotCRP tests for IACR's fork: the body of the
// paper webhook sent to AICheck (iacr/pdf_webhook.php). Not part of upstream
// HotCRP.

require_once(__DIR__ . "/../iacr/pdf_webhook.php");

class IACR_PdfWebhook_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_root;
    /** @var int */
    private $pid;

    const O1 = "0000-0002-1825-0097";

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_root = $conf->root_user();
    }

    /** @param object $pj
     * @return ?array<string,mixed> */
    private function save($pj) {
        $ps = new PaperStatus($this->u_root);
        xassert($ps->save_paper_json($pj), $ps->full_feedback_text());
        $this->pid = $ps->paperId;
        return pdf_webhook_payload($ps);
    }

    function test_new_draft_carries_metadata() {
        $this->conf->save_refresh_setting("sub_blind", Conf::BLIND_ALWAYS);
        $p = $this->save((object) [
            "id" => "new", "title" => "Webhook paper", "abstract" => "An abstract",
            "authors" => [
                (object) ["name" => "Josiah Carberry", "email" => "carberry@_.com", "affiliation" => "Brown", "orcid" => self::O1],
                (object) ["name" => "No Orcid", "email" => "noorcid@_.com"]
            ]
        ]);
        xassert_eqq($p["events"], ["paper_updated"]);
        xassert_eqq($p["pid"], $this->pid);
        xassert_eqq($p["submitted"], false);
        xassert_eqq((array) $p["documents"], []);
        $pj = $p["paper"];
        xassert_eqq($pj->title, "Webhook paper");
        xassert_eqq($pj->abstract, "An abstract");
        xassert_eqq($pj->status, "draft");
        // authors are included although the venue is blind
        xassert_eqq(count($pj->authors), 2);
        xassert_eqq($pj->authors[0]["email"], "carberry@_.com");
        xassert_eqq($pj->authors[0]["affiliation"], "Brown");
        xassert_eqq($pj->authors[0]["orcid"], self::O1);
        xassert_eqq($pj->authors[0]["orcid_confirmed"], false);
        xassert(!isset($pj->authors[1]["orcid"]));
        // no reviews, and the body encodes
        xassert(!isset($pj->reviews));
        xassert(is_string(json_encode($p)));
    }

    function test_unchanged_save_sends_nothing() {
        xassert_eqq($this->save((object) ["id" => $this->pid, "title" => "Webhook paper"]), null);
    }

    function test_title_edit_is_paper_updated() {
        $p = $this->save((object) ["id" => $this->pid, "title" => "Webhook paper, revised"]);
        xassert_eqq($p["events"], ["paper_updated"]);
        xassert_eqq($p["paper"]->title, "Webhook paper, revised");
    }

    function test_pdf_upload_and_submit() {
        $p = $this->save((object) ["id" => $this->pid,
            "submission" => (object) ["content" => "%PDF-webhook\n", "type" => "application/pdf",
                                      "filename" => "carberry_crypto.pdf"]]);
        xassert_eqq($p["events"], ["submission_pdf_uploaded"]);
        xassert_eqq($p["submitted"], false);
        $hash = $p["documents"]->submission["hash"];
        xassert_eqq($p["paper"]->submission->hash, $hash);
        // HotCRP kept the uploaded file name, but the webhook leaves it out
        xassert_eqq($this->conf->checked_paper_by_id($this->pid)->document(DTYPE_SUBMISSION, 0, true)->filename,
                    "carberry_crypto.pdf");
        xassert(!isset($p["paper"]->submission->filename));
        xassert_not_str_contains(json_encode($p), "carberry_crypto");

        $p = $this->save((object) ["id" => $this->pid,
            "status" => (object) ["submitted" => true]]);
        xassert_eqq($p["events"], ["submission_submitted"]);
        xassert_eqq($p["submitted"], true);
        xassert_eqq($p["paper"]->status, "submitted");
        xassert_eqq($p["documents"]->submission["hash"], $hash);

        // a new PDF and a new title in one save
        $p = $this->save((object) ["id" => $this->pid, "title" => "Webhook paper 3",
            "submission" => (object) ["content" => "%PDF-webhook 3\n", "type" => "application/pdf"]]);
        xassert_eqq($p["events"], ["submission_pdf_uploaded", "paper_updated"]);
        xassert_eqq($p["submitted"], true);
    }

    function test_cleanup() {
        foreach (["Paper", "PaperConflict", "PaperOption", "PaperStorage", "PaperTopic"] as $table) {
            $this->conf->qe("delete from {$table} where paperId=?", $this->pid);
        }
        $this->conf->save_refresh_setting("sub_blind", null);
    }
}
