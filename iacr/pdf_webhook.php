<?php
// iacr/pdf_webhook.php -- notify an external service (AICheck) when a
// paper is saved: a PDF uploaded, the paper submitted, withdrawn or revived,
// or its other fields changed. The notice carries the paper's metadata, including authors, which
// an API token for a PC member or bot cannot read in a blind venue; the
// receiver still fetches the PDFs through the HotCRP REST API.
//
// The following are required in conf/options.php:
//   require_once(__DIR__ . "/../iacr/pdf_webhook.php");
//   $Opt["hooks"]["paper_saved"][] = "pdf_webhook_paper_saved";
//   $Opt["aicheckUrl"]    = "https://aicheck.iacr.org/api/1.0/";   // POSTs to webhook/paper under this
//   $Opt["aicheckSecret"] = "...";     // HMAC-SHA256 key shared with the receiver
//
// Requires the one-line core patch that calls the "paper_saved" hook from
// PaperStatus::log_save_activity(), and the IACR patch to
// Status_Assigner::execute() (src/assigners/a_status.php) that calls
// pdf_webhook_status_changed() when a paper is withdrawn or revived. That is
// how the paper page's Withdraw and Revive buttons work, and they never save
// through PaperStatus. The patch calls the function directly, not as a hook,
// so sites that already have the lines above need no new one.
//
// One POST per save that has at least one event. The body is JSON:
//   "events": one or more of
//       "submission_pdf_uploaded"  the submission PDF changed
//       "final_pdf_uploaded"       the final (camera-ready) PDF changed
//       "submission_submitted"     the paper went from draft to submitted on
//                                  this save (PaperStatus::SSF_NEWSUBMIT)
//       "paper_updated"            another field changed (title, abstract,
//                                  authors and their ORCID iDs, ...)
//       "paper_withdrawn"          the paper was withdrawn
//       "paper_revived"            a withdrawn paper was revived, from the
//                                  paper page or by a save; a save that
//                                  revives it as submitted also sends
//                                  "submission_submitted"
//   "submitted": the paper's state after the save (timeSubmitted > 0): true
//       for a submitted paper whatever the events, false for a draft or a
//       withdrawn paper
//   "withdrawn": true if the paper is withdrawn after the save
//   "paper": the paper as HotCRP's root account sees it, in the format of
//       GET /api/{p}/paper (PaperExport::paper_json): title, abstract,
//       authors (with "orcid" and "orcid_confirmed"), contacts, topics,
//       custom fields, PC conflicts, status, decision, tags, and document
//       metadata, but never the file names that documents were uploaded
//       under: HotCRP shows a submission's file name only to those who may
//       see its authors, as it may name them. No reviews or comments. In a
//       blind venue this includes what the receiver's API token may not see,
//       so the receiver must not show it to reviewers.
//   "conference", "pid", "time", and "documents": {"submission"?, "final"?},
//       each {"dt", "hash"}, for the PDFs the paper has after the save
// AICheck's copy of this list is the PaperWebhook docstring in its api.py.
//
// Saves that change nothing listed send nothing. Other changes made outside a
// paper save (tags, decisions, review assignments) send nothing.

/** Test seam: if an array, payloads are appended to it instead of sent. */
class PdfWebhook {
    /** @var ?list<array<string,mixed>> */
    static public $captured = null;
}

function pdf_webhook_paper_saved(PaperStatus $ps) {
    $conf = $ps->conf;
    if (!$ps->paperId
        || !$conf->opt("aicheckUrl")
        || !$conf->opt("aicheckSecret")
        || ($payload = pdf_webhook_payload($ps)) === null) {
        return;
    }
    pdf_webhook_send($conf, $payload);
}

/** Called by Status_Assigner (IACR patch) after a paper is withdrawn or
 * revived, once the change is in the database. */
function pdf_webhook_status_changed(Conf $conf, int $pid, bool $withdrawn) {
    if (!$conf->opt("aicheckUrl") || !$conf->opt("aicheckSecret")) {
        return;
    }
    $prow = $conf->paper_by_id($pid, $conf->root_user(), ["topics" => true, "options" => true]);
    if ($prow) {
        pdf_webhook_send($conf, pdf_webhook_body($conf, $prow, [$withdrawn ? "paper_withdrawn" : "paper_revived"]));
    }
}

/** Send a payload to AICheck, signed, after the response is flushed.
 * @param array<string,mixed> $payload */
function pdf_webhook_send(Conf $conf, $payload) {
    if (is_array(PdfWebhook::$captured)) {
        PdfWebhook::$captured[] = $payload;
        return;
    }
    $url = rtrim($conf->opt("aicheckUrl"), "/") . "/webhook/paper";
    $secret = $conf->opt("aicheckSecret");
    $pid = $payload["pid"];
    $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($body === false) {
        error_log("pdf_webhook #{$pid}: could not encode: " . json_last_error_msg());
        return;
    }

    // Send after the response is flushed (under PHP-FPM) so the author never waits.
    register_shutdown_function(function () use ($url, $secret, $body, $pid) {
        if (function_exists("fastcgi_finish_request")) {
            fastcgi_finish_request();
        }
        $ts = (string) time();
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                "Content-Type: application/json",
                "X-AICheck-Timestamp: {$ts}",
                "X-AICheck-Signature: sha256=" . hash_hmac("sha256", "{$ts}.{$body}", $secret)
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($code < 200 || $code >= 300) {
            error_log("pdf_webhook #{$pid}: notify failed: " . (curl_error($ch) ?: "HTTP {$code}"));
        }
        curl_close($ch);
    });
}

/** The body of the webhook for this save, or null if the save has no event.
 * Separate from sending, so tests can check it.
 * @return ?array<string,mixed> */
function pdf_webhook_payload(PaperStatus $ps) {
    $conf = $ps->conf;
    $events = [];
    $updated = false;
    foreach ($ps->changed_fields() as $f) {
        if ($f->id === DTYPE_SUBMISSION) {
            $events[] = "submission_pdf_uploaded";
        } else if ($f->id === DTYPE_FINAL) {
            $events[] = "final_pdf_uploaded";
        } else {
            $updated = true;
        }
    }
    if (($ps->save_status() & PaperStatus::SSF_NEWSUBMIT) !== 0) {
        $events[] = "submission_submitted";      // draft -> ready for review
    }
    if (($ps->save_status() & PaperStatus::SSF_WITHDRAWN) !== 0) {
        $events[] = "paper_withdrawn";
    } else if (($ps->save_status() & PaperStatus::SSF_REVIVED) !== 0) {
        $events[] = "paper_revived";
    } else if ($updated) {
        $events[] = "paper_updated";
    }
    if (empty($events)) {
        return null;
    }
    return pdf_webhook_body($conf, $ps->saved_prow(), $events);
}

/** The body of a webhook with these events, for the paper as saved.
 * @param list<string> $events
 * @return array<string,mixed> */
function pdf_webhook_body(Conf $conf, PaperInfo $prow, $events) {
    $docs = [];
    foreach ([DTYPE_SUBMISSION => "submission", DTYPE_FINAL => "final"] as $dt => $key) {
        if (($doc = $prow->document($dt))) {
            $docs[$key] = ["dt" => $dt, "hash" => $doc->text_hash()];
        }
    }
    // The root account sees every field, including authors in a blind venue.
    // Loaded afresh, so the JSON shows the paper as saved. Uploaded file
    // names are left out of every document, attachments included: the
    // receiver does not use them, and they may name the authors.
    $pex = (new PaperExport($conf->root_user()))
        ->set_include_permissions(false)
        ->set_ignore_soft_word_limits(true)
        ->on_document_export(function ($d) {
            unset($d->filename);
        });
    return [
        "events" => $events,
        "conference" => $conf->opt("shortName"),
        "pid" => $prow->paperId,
        "documents" => (object) $docs,
        "submitted" => $prow->timeSubmitted > 0,
        "withdrawn" => $prow->timeWithdrawn > 0,
        "paper" => $pex->paper_json($prow->paperId),
        "time" => time()
    ];
}
