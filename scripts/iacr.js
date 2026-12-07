/* 
 *  A checkbox in HotCRP has a label that is also clickable. We want to make
 *  the checkbox unclickable, so we also have to remove the js-click-child
 *  class from the label of the checkbox.
 */
function removeClickEventOnCheckbox(cb) {
  // This will make the label unclickable.
  cb.parentNode.parentNode.parentNode.classList.remove('js-click-child');
  // This makes the checkbox unclickable. We can't make it disabled
  // because then it isn't submitted.
  cb.addEventListener('click', function(event) {
    event.preventDefault();
    event.stopImmediatePropagation();
    return true;
  });
}

/*
 *  This is used on the paper submission form.
 */
function iacrSubmitAndUploadCheckboxes() {
  let checkboxes = document.querySelectorAll('.IACRCB_PaperOption');
  for (let i = 0; i < checkboxes.length; i++) {
    removeClickEventOnCheckbox(checkboxes[i]);
  }
}

/*
 *  Check the resubmission URL field (PaperOption::IACR_SUBMISSIONURL_ID) on
 *  the paper submission form.
 */
addEventListener("load", () => {
  // Find the field by ID; fall back to the element ID made from its name.
  const urlfield = document.querySelector('textarea[name="opt3888"]')
    || document.querySelector('textarea#resubmission');
  if (!urlfield) {
    return;
  }
  const re = /^https:\/\/submit\.iacr\.org\/[a-zA-Z0-9_]+\/paper\/[0-9]{1,4}$/;
  function check() {
    // An empty field is fine: HotCRP checks required fields itself. A hidden
    // field is skipped, since the browser would still enforce the error and
    // block Save with no visible message.
    const ok = urlfield.value === ""
      || urlfield.offsetParent === null
      || re.test(urlfield.value);
    urlfield.setCustomValidity(ok ? "" : "The URL should have the form https://submit.iacr.org/<venue>/paper/<number>");
    return ok;
  }
  // Update silently while typing; show the message once the edit is done.
  urlfield.addEventListener("input", check);
  urlfield.addEventListener("change", () => {
    if (!check()) {
      urlfield.reportValidity();
    }
  });
  // A condition can hide the field after the URL was entered; recheck on
  // any click in the form, which runs before the browser validates on Save.
  if (urlfield.form) {
    urlfield.form.addEventListener("click", check, true);
  }
});

/*
 *  Keep the designated-author dropdown (DesignatedAuthor_PaperOption) in step
 *  with the author list on the paper submission form. Choices are the authors
 *  with both an email and a name. A chosen author who is no longer listed
 *  stays selected, marked, so the author notices; the server reports it.
 */
addEventListener("load", () => {
  const selects = document.querySelectorAll("select.iacr-designated-author");
  if (!selects.length) {
    return;
  }
  function authors(form) {
    const list = [], seen = new Set;
    // `form.elements` skips the row template, which lives in a <template>
    for (const e of form.elements) {
      const m = /^authors:(\d+):email$/.exec(e.name || "");
      if (!m) {
        continue;
      }
      const email = e.value.trim(),
        ne = form.elements["authors:" + m[1] + ":name"],
        name = ne ? ne.value.trim().replace(/\s+/g, " ") : "",
        lemail = email.toLowerCase();
      if (/^[^\s@]+@[^\s@]+$/.test(email) && name !== "" && !seen.has(lemail)) {
        seen.add(lemail);
        list.push({email: email, label: name + " <" + email + ">"});
      }
    }
    return list;
  }
  function rebuild(sel) {
    const cur = sel.value, lcur = cur.toLowerCase(),
      want = [["", "(Choose one)"]];
    let value = "";
    for (const au of authors(sel.form)) {
      want.push([au.email, au.label]);
      if (cur !== "" && au.email.toLowerCase() === lcur) {
        value = au.email;
      }
    }
    if (cur !== "" && value === "") {
      want.push([cur, cur + " (not an author)"]);
      value = cur;
    }
    // leave the menu alone if nothing changed, so an open menu isn't reset
    const have = Array.from(sel.options, o => [o.value, o.text]);
    if (JSON.stringify(have) !== JSON.stringify(want)) {
      sel.replaceChildren(...want.map(([v, t]) => new Option(t, v)));
    }
    if (sel.value !== value) {
      sel.value = value;
      sel.dispatchEvent(new Event("change", {bubbles: true}));
    }
  }
  for (const sel of selects) {
    const form = sel.form;
    if (!form) {
      continue;
    }
    let timer = null;
    const update = () => {
      timer && clearTimeout(timer);
      timer = setTimeout(() => { timer = null; rebuild(sel); }, 200);
    };
    rebuild(sel);
    // typing in an author field
    form.addEventListener("input", (evt) => {
      if (evt.target.name && evt.target.name.startsWith("authors:")) {
        update();
      }
    });
    // HotCRP sends `fieldchange` (with jQuery) for changes, including rows
    // that are reordered or removed
    if (window.jQuery) {
      window.jQuery(form).on("fieldchange", (evt) => {
        if (evt.changeTarget !== sel) {
          update();
        }
      });
    } else {
      form.addEventListener("change", update);
    }
  }
});
