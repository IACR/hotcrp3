<?php
// o_designatedauthor.php -- HotCRP helper class for IACR's designated-author
// field. Not part of upstream HotCRP.

/* A dropdown naming one of the submission's authors. The value is that
   author's email (value 1, data = email); the name is looked up in the
   author list, so a corrected name carries over. On save, the email must
   belong to a current author who has a name; the check runs once all fields
   are parsed, so it sees the edited author list. On the form, scripts/iacr.js
   rebuilds the choices as the author list is edited.

   The field identifies an author, so it is never visible to those who can't
   see the authors. */
class DesignatedAuthor_PaperOption extends PaperOption {
    function __construct(Conf $conf, $args) {
        parent::__construct($conf, $args);
        if ($this->visibility() === self::VIS_SUB) {
            $this->set_visibility(self::VIS_AUTHOR);
        }
    }

    /** @return bool */
    static function author_eligible(Author $au) {
        return validate_email($au->email) && $au->name() !== "";
    }

    /** Return the authors that can be chosen, in the (possibly edited)
     * author list of `$prow`.
     * @return list<Author> */
    static function eligible_authors(PaperInfo $prow) {
        $aov = $prow->force_option(PaperOption::AUTHORSID);
        $aus = [];
        foreach (Authors_PaperOption::author_list($aov) as $au) {
            if (self::author_eligible($au)
                && !Author::find_by_email($au->email, $aus)) {
                $aus[] = $au;
            }
        }
        return $aus;
    }

    /** @return string */
    static function author_label(Author $au) {
        return $au->name() . " <" . $au->email . ">";
    }

    function value_present(PaperValue $ov) {
        return (string) $ov->data() !== "";
    }
    function value_compare($av, $bv) {
        $av = $av ? (string) $av->data() : "";
        $bv = $bv ? (string) $bv->data() : "";
        if ($av === "" || $bv === "") {
            return ($av === "" ? 1 : 0) <=> ($bv === "" ? 1 : 0);
        }
        return strcasecmp($av, $bv);
    }
    function value_export_json(PaperValue $ov, PaperExport $pex) {
        $email = (string) $ov->data();
        if ($email === "") {
            return null;
        }
        $j = ["email" => $email];
        if (($au = $ov->prow->author_by_email($email))
            && $au->name() !== "") {
            $j["name"] = $au->name();
        }
        return (object) $j;
    }

    /** @param string $email
     * @return PaperValue */
    private function make_value(PaperInfo $prow, $email) {
        $email = trim($email);
        if ($email === "" || $email === "0") {
            return PaperValue::make($prow, $this);
        }
        return PaperValue::make($prow, $this, 1, $email);
    }
    function parse_qreq(PaperInfo $prow, Qrequest $qreq) {
        return $this->make_value($prow, (string) $qreq[$this->formid]);
    }
    function parse_json_user(PaperInfo $prow, $j, Contact $user) {
        if ($j === null || $j === false || $j === "") {
            return PaperValue::make($prow, $this);
        } else if (is_object($j) && is_string($j->email ?? null)) {
            return $this->make_value($prow, $j->email);
        } else if (is_string($j)) {
            return $this->make_value($prow, $j);
        }
        return PaperValue::make_estop($prow, $this, "<0>Expected an author’s email");
    }

    function value_reconcile(PaperValue $ov, PaperStatus $ps) {
        // Runs once all fields are parsed, so the author list is current.
        // Report once: reconciliation can run several rounds.
        $key = $ps->option_key($this);
        if (!$this->value_present($ov)
            || !$this->test_exists($ov->prow)
            || $ps->has_message_at($key)) {
            return null;
        }
        $aov = $ov->prow->force_option(PaperOption::AUTHORSID);
        $au = Author::find_by_email($ov->data(), Authors_PaperOption::author_list($aov));
        if ($au && $au->name() !== "") {
            // store the email as the author list spells it
            if ($au->email !== $ov->data()) {
                return PaperValue::make($ov->prow, $this, 1, $au->email);
            }
            return null;
        }
        $status = $ov->prow->want_submitted() ? MessageSet::ERROR : MessageSet::WARNING;
        if ($au) {
            $msg = "<0>The designated author must have a name in the author list";
        } else {
            $msg = "<0>The designated author must be one of the authors";
        }
        $ps->append_item(new MessageItem($status, $key, $msg));
        return null;
    }

    function print_web_edit(PaperTable $pt, $ov, $reqov) {
        $pt->print_editable_option_papt($this, null, ["for" => $this->readable_formid()]);
        $opts = ["" => "(Choose one)"];
        foreach (self::eligible_authors($ov->prow) as $au) {
            $opts[$au->email] = self::author_label($au);
        }
        // match values to choices without regard to case; keep a requested
        // value that is not an author, so it is not lost
        $value = (string) $ov->data();
        $reqvalue = (string) $reqov->data();
        foreach (array_keys($opts) as $k) {
            if ($k !== "" && strcasecmp($k, $value) === 0) {
                $value = $k;
            }
            if ($k !== "" && strcasecmp($k, $reqvalue) === 0) {
                $reqvalue = $k;
            }
        }
        if (!isset($opts[$reqvalue])) {
            $opts[$reqvalue] = "{$reqvalue} (not an author)";
        }
        echo '<div class="papev">',
            Ht::select($this->formid, $opts, $reqvalue, [
                "id" => $this->readable_formid(),
                "class" => $pt->control_class($this->formid, "iacr-designated-author"),
                "data-default-value" => $value
            ] + $pt->sf_aria($this)),
            "</div></div>\n\n";
    }

    function render(FieldRender $fr, PaperValue $ov) {
        $email = (string) $ov->data();
        if ($email === "") {
            return;
        }
        $au = $ov->prow->author_by_email($email);
        $fr->set_text($au && $au->name() !== "" ? self::author_label($au) : $email);
    }

    function search_examples(Contact $viewer, $venue) {
        return [$this->has_search_example(), $this->text_search_example()];
    }
    function parse_search(SearchWord $sword, PaperSearch $srch) {
        if ($sword->compar === "") {
            return new OptionText_SearchTerm($srch->user, $this, $sword->cword);
        }
        return null;
    }
    function present_script_expression() {
        return ["type" => "text_present", "formid" => $this->formid];
    }
}
