<?php
// iacr/pdf_webhook.php -- notify an external service (AICheck) when a
// paper is saved: a PDF uploaded, the paper submitted, or its other fields
// changed. The notice carries the paper's metadata, including authors, which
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
// PaperStatus::log_save_activity().
//
// One POST per save that has at least one event. The body is JSON:
//   "events": one or more of
//       "submission_pdf_uploaded"  the submission PDF changed
//       "final_pdf_uploaded"       the final (camera-ready) PDF changed
//       "submission_submitted"     the paper went from draft to submitted on
//                                  this save (PaperStatus::SSF_NEWSUBMIT)
//       "paper_updated"            another field changed (title, abstract,
//                                  authors and their ORCID iDs, ...), or the
//                                  save withdrew the paper
//   "submitted": the paper's state after the save (timeSubmitted > 0): true
//       for a submitted paper whatever the events, false for a draft or a
//       withdrawn paper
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
// Saves that change nothing listed send nothing. Changes made outside a paper
// save (withdrawing from the paper page, tags, decisions, assignments) do not
// call this hook.

function pdf_webhook_paper_saved(PaperStatus $ps) {
    $conf = $ps->conf;
    if (!$ps->paperId
        || !($url = $conf->opt("aicheckUrl"))
        || !($secret = $conf->opt("aicheckSecret"))
        || ($payload = pdf_webhook_payload($ps)) === null) {
        return;
    }
    $url = rtrim($url, "/") . "/webhook/paper";
    $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($body === false) {
        error_log("pdf_webhook #{$ps->paperId}: could not encode: " . json_last_error_msg());
        return;
    }
    $pid = $ps->paperId;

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
        $updated = true;
    }
    if ($updated) {
        $events[] = "paper_updated";
    }
    if (empty($events)) {
        return null;
    }

    $prow = $ps->saved_prow();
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
        "pid" => $ps->paperId,
        "documents" => (object) $docs,
        "submitted" => $prow->timeSubmitted > 0,
        "paper" => $pex->paper_json($ps->paperId),
        "time" => time()
    ];
}
