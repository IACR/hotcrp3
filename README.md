# This is an IACR version of HotCRP.

IACR Changes
------------

This is a fork of hotcrp that adds some features for integration with
the IACR publishing workflow. These features include:
1. Automatically identifying potential conflicts of interest using [cryptodb](https://iacr.org/cryptodb). We
   may switch to using a subset of DBLP in the future.
2. Adding some fields to the submission form for authors:
   a. Uploading the final version.
   b. Filling out copyright or license form.
   c. Upload of slides and videos to an external web hosting framework
      to facilitate integration with a conference website.
3. Admin ability to upload the list of accepted papers to the
   [IACR program editor](https://iacr.org/tools/program) and IACR conference websites.
4. Creation of LNCS front matter (where appropriate). This is a drag-and-drop web editor.
5. Several IACR-specific submission field types (`PaperOption` subclasses),
   described in the next section.

IACR submission field types
---------------------------

In HotCRP, each field on the submission form is a `PaperOption`, and its
type is chosen from `etc/optiontypes.json`. This fork adds the types below.
They appear in a field's **Type** menu on the Settings → Submission form
page alongside HotCRP's own types.

* **IACR Checkbox** (`iacrcb`, `IACRCB_PaperOption` in `src/paperoption.php`).
  A checkbox paired with a button linking to an external IACR service, such as
  uploading the final version or filling out the copyright form. The author
  cannot tick the box directly (`scripts/iacr.js` blocks it). Instead, the
  external service calls back into HotCRP to set it when the author finishes.
  The link is built by `get_iacr_url()` in `iacr/api/util.php` and carries an
  HMAC so the service can authenticate the request.
* **IACR Link** (`iacrlink`, `IACRLink_PaperOption`). A button linking to an
  external IACR service, with no checkbox and no callback. It is used for
  actions authors may repeat, such as uploading slides or a video.
* **IACR dropdown** (`iacrdropdown`, `IACRDropdown_PaperOption`). A variant of
  HotCRP's dropdown field, written for the CiC publication-type selector.
* **Designated author** (`designatedauthor`, `DesignatedAuthor_PaperOption`
  in `src/options/o_designatedauthor.php`). A dropdown for choosing one of the
  submission's authors. Program chairs can add it from the **Add submission
  field** menu.
  - Only authors with both a name and an email are listed. The list updates as
    the author list is edited on the form (handled in `scripts/iacr.js`).
  - The field stores the chosen author's email. The name is looked up from the
    author list, so a corrected name carries over.
  - On save, the email must belong to a current author who has a name. If the
    chosen author has been removed, saving a draft gives a warning and
    completing the submission gives an error.
  - Because it identifies an author, it is never shown to people who cannot
    see the authors.
  - The first one added gets the fixed ID `IACR_DESIGNATED_AUTHOR_ID` (4010)
    if that ID is free; any others get ordinary IDs.

Some IACR fields also rely on fixed option IDs, defined as constants on
`PaperOption` in `src/paperoption.php`. The script that creates each instance
installs them with these IDs, and other code finds them by ID:

| Constant | ID | Use |
|---|---|---|
| `IACR_FINAL_ID` | 3333 | Upload of the final version (IACR Checkbox) |
| `IACR_COPYRIGHT_ID` | 3444 | Copyright or license form (IACR Checkbox) |
| `IACR_SLIDES_ID` | 3555 | Slides upload (IACR Checkbox or IACR Link) |
| `IACR_VIDEO_ID` | 3666 | Video upload (IACR Link) |
| `IACR_PUBTYPE_ID` | 3777 | Publication type, e.g. Research, SoK, Corrigendum |
| `IACR_SUBMISSIONURL_ID` | 3888 | URL of an earlier submission, used to recover its submission date |
| `IACR_FORMER_DOI_ID` | 4001 | DOI of the paper a Corrigendum or Addendum corrects |
| `IACR_DESIGNATED_AUTHOR_ID` | 4010 | Designated author |
| `IACR_AI_DISCLOSURE_ID` | 4020 | AI disclosure |
| `IACR_AI_REVIEW_ID` | 4030 | AI review |

Chairs cannot delete the final-version, copyright, publication-type,
former-DOI, designated-author, AI-disclosure and AI-review fields, because
outside servers look them up by ID (see `PaperOption::is_iacr_undeletable_id()`).
The AI-disclosure and AI-review fields are also always required to complete a
submission, whatever the setup script stores; the settings page shows Required
as fixed and refuses a change (see `PaperOption::is_iacr_submit_required_id()`).
On the settings page, `stylesheets/iacr.css` also freezes the publication-type
choices (3777), because outside code reads them by number (3 = Corrigendum,
4 = Addendum) and the former-DOI field's condition names them. This is only a
CSS lock; the server still accepts changes.
On the settings page,
fields with IDs 3333–4001 are styled as IACR fields (the `iacroption` class),
and `stylesheets/iacr.css` hides their Required, Visibility and Display
controls. The designated-author field (4010) is shown as an ordinary field, so
chairs can set those options.
A text field with ID 4001 is handled by `IACRFormerDOI_PaperOption`, which
requires a DOI starting with `10.` for a Corrigendum or Addendum.
A text field with ID 3888 is handled by `IACRSubmissionURL_PaperOption`, which
only accepts a URL of the form `https://submit.iacr.org/<venue>/paper/<number>`,
the same pattern `scripts/iacr.js` checks in the browser.

We use a python script to produce a new instance of HotCRP for each IACR
conference or journal issue. That script is about a thousand lines and uses this
codebase to start from, but customizes it based on some command line flags
to specify the venue (e.g., eurocrypt), year, volume, issue, etc.  Features are
added for each instance as appropriate, including

1. integration with publish.iacr.org for cic.iacr.org.
2. integration with www.iacr.org to accept uploaded final versions, slides, and videos.
3. choice of an appropriate license/copyright form. These are stored externally from HotCRP.
4. policy choices (e.g, blind submissions, long papers, resubmissions, keywords, areas).

HotCRP is an amazing piece of software, but I still have a wishlist for the future:
1. Stability rather than new features.
2. Improved readability of code. There are very few comments thoughout the code, which
   makes it a challenge to modify.
3. Use of a template system to separate most logic and workflow from presentation.
   A natural candidate would be Twig, which is now very stable for PHP and shares
   some syntax with other systems like jinja. The current HotCRP system has
   excretion of HTML fragments scattered throughout the code with over 1600
   invocations of `echo`, which makes it difficult to work with. Unfortunately
   this would be an almost complete rewrite of HotCRP.

HotCRP can be regarded in the first of three steps in a publishing system for journals
and conferences, namely

1. submission, review, and acceptance (HotCRP).
2. production and copy editing (ours is based on automatic LaTeX processing).
3. publishing, archiving, and indexing

Papers move in one direction 1 => 2 => 3.  HotCRP is the most complicated of
these three parts because it mediates interaction between many parties. We
accomplish 1 => 2 by providing external authenticated links in HotCRP pointing
to the external system. In some cases (like successful upload of a final paper)
there will be a REST API call made back to HotCRP (we use our own API that sets
paper options with pre-defined IDs). This allows authors to know when they are
finished with their paper in HotCRP. Authentication is done via simple HMACS
with shared keys. We do not rely upon the HTTPS layer for authentication.

We plan to make our platform for #2 open source in the future. It's currently
11K lines of python and 6K lines of HTML templates. It runs LaTeX in a docker
container when an author uploads their final version, and gives feedback to
authors, copy editors, and editors.  For more information, see [this
paper](https://arxiv.org/abs/2301.08277) and [this blog
post](https://sigcrap.org/2023/12/a-new-academic-journal-publishing-platform/).
The third part is the easiest, and we may also make ours open source in the
future.  Both 2 and 3 are written in python.

HotCRP Conference Review Software [![Build Status](https://github.com/kohler/hotcrp/actions/workflows/tests.yml/badge.svg)](https://github.com/kohler/hotcrp/actions/workflows/tests.yml)
=================================

HotCRP is awesome software for managing review processes, especially for
academic conferences. It supports paper submission, review and comment
management, rebuttals, and PC meetings. Its main strengths are flexibility and
ease of use for reviewers, especially through smart paper search and tagging. It
has been widely used in computer science conferences and for internal review
processes at several large companies.

HotCRP is the open-source version of the software running on
[hotcrp.com](https://hotcrp.com). If you want to run HotCRP without setting
up your own server, use hotcrp.com.


Getting help
------------

Extensive online help has more on configuring and using HotCRP. See also:

* [HotCRP development manual](./devel/manual/index.md): Learn about
  advanced configuration, software internals, and developing extensions.
* [HotCRP OpenAPI specification](https://hotcrp.com/devel/api/): Defines the
  HotCRP API (local specification in
  [devel/openapi.json](./devel/openapi.json)).
* [Hotcrapi](./devel/manual/hotcrapi.md): Command-line interface for HotCRP API
  access.

Prerequisites
-------------

HotCRP runs on Unix, including Mac OS X. It requires the following
software:

* Nginx, https://nginx.org/ \
  (Or [Apache](https://httpd.apache.org), or another web server that works with PHP)
* PHP version 8.1 or higher, http://php.net/
  - Including MySQL support, php-fpm, and php-intl
  - Some features may require later versions of PHP.
* MariaDB, https://mariadb.org/
* Poppler’s version of pdftohtml, https://poppler.freedesktop.org/ (only
  required for format checking)

You may need to install additional packages, such as php85, php85-fpm,
php85-intl, php85-mysqlnd, zip, poppler-utils, and sendmail or postfix.


Installation
------------

1. Run `lib/createdb.sh` to create the database. Use `lib/createdb.sh OPTIONS`
   to pass options to MariaDB, such as `--user` and `--password`. Many MariaDB
   installations require privilege to create tables, so you may need `sudo
   lib/createdb.sh OPTIONS`. Run `lib/createdb.sh --help` for more
   information. You will need to decide on a name for your database (no spaces
   allowed).

   The username and password information for the conference database is stored
   in `conf/options.php`. You must ensure that your PHP can read this file; it
   is marked as world-unreadable by default.

   If you don’t want to run `lib/createdb.sh`, you will have to create your
   own database and user, initialize the database with the contents of
   `src/schema.sql`, and create `conf/options.php` (using
   `etc/distoptions.php` as a guide).

2. Edit `conf/options.php`, which is annotated to guide you.

3. Configure your web server so that all accesses to the HotCRP site are
   handled by HotCRP’s `index.php` script. The right way to do this depends on
   your choice of server. We recommend using `php-fpm` with Nginx, but Apache
   also works. In the following examples, `SITE/testconf` is configured for a
   HotCRP installation in `/home/kohler/hotcrp`.

   **Nginx**: Configure Nginx to redirect accesses to `php-fpm` and the HotCRP
   `index.php` script. This example code would go in a `server` block, and
   assumes that `php-fpm` is listening on port 9000:

   ```
   location /testconf/ {
       fastcgi_pass 127.0.0.1:9000;
       fastcgi_split_path_info ^(/testconf)(/[\s\S]*)$;
       fastcgi_param SCRIPT_FILENAME /home/kohler/hotcrp/index.php;
       include fastcgi_params;
   }
   ```

   If you serve HotCRP on a nonstandard port, you may need `fastcgi_param
   HTTP_HOST $host:$server_port;` after `include fastcgi_params`.

   **Apache with mod_proxy and `php-fpm`**: Add a `ProxyPass`.

   ```
   ProxyPass "/testconf" "fcgi://localhost:9000/home/kohler/hotcrp/index.php"
   ```

   (If your site path is `"/"`, you will need something like `ProxyPass "/"
   "fcgi://localhost:9000/home/kohler/hotcrp/index.php/"`—note the trailing
   slash.)

   **Apache with mod_php _(not recommended)_**: Add a `ScriptAlias` for the
   HotCRP `index.php` script and a `<Directory>` for the installation.

   ```
   ScriptAlias "/testconf" "/home/kohler/hotcrp/index.php"
   <Directory "/home/kohler/hotcrp">
     Options None
     AllowOverride none
     Require all denied
     <Files "index.php">
       Require all granted
     </Files>
   </Directory>
   ```

   **General notes**: Everything under the site path (here, `/testconf`)
   should be served by HotCRP. This normally happens automatically, but if the
   site path is `/`, you may need to turn off your server’s default handlers
   for subdirectories such as `/doc`.

   The `images`, `scripts`, and `stylesheets` subdirectories contain static
   files that any user may access. It is safe to configure your server to
   serve those directories directly, without involving PHP.

4. Update PHP settings.

   The first three settings, `upload_max_filesize`, `post_max_size`, and
   `max_input_vars`, may be changed system-wide or in HotCRP’s `.htaccess` and
   `.user.ini` files.

   * `upload_max_filesize`: Set to the largest file upload HotCRP should accept.
     `15M` is a good default.

   * `post_max_size`: Set to the largest total upload HotCRP should accept. Must
     be at least as big as `upload_max_filesize`. `20M` is a good default.

   * `max_input_vars`: Set to the largest number of distinct input variables
     HotCRP should accept. `4096` is a good default.

   The last setting, `session.gc_maxlifetime`, must be changed globally. This
   provides an upper bound on HotCRP session lifetimes (the amount of idle time
   before a user is logged out automatically). On Unix machines, systemwide PHP
   settings are often stored in `/etc/php.ini`. The suggested value for this
   setting is 86400, e.g., 24 hours:

   ```
   session.gc_maxlifetime = 86400
   ```

   If you want sessions to expire sooner, we recommend you set
   `session.gc_maxlifetime` to 86400 anyway, then edit `conf/options.php` to set
   `$Opt["sessionLifetime"]` to the correct session timeout.

5. Edit MariaDB’s my.cnf (typical locations: `/etc/mariadb/my.cnf` or
   `/etc/mariadb/mysql.conf.d/mysqld.cnf`) to ensure that MySQL can handle
   paper-sized objects.  It should contain something like this:

        [mysqld]
        max_allowed_packet=32M

   max_allowed_packet must be at least as large as the largest paper you are
   willing to accept. It defaults to 1M on some systems, which is not nearly
   large enough. HotCRP will warn you if it is too small. Some MariaDB or MySQL
   setups, such as on Mac OS X, may not have a my.cnf by default; just create
   one. If you edit my.cnf, also restart the database server.

6. Enable a mail transport agent, such as Postfix or Sendmail. You may need help
   from an administrator to ensure HotCRP can send mail.

7. Sign in to the site to create an account. The first account created
   automatically receives system administrator privilege.

You can set up everything else through the web site itself.

Configuration notes:

- HotCRP PHP scripts can take a lot of memory. By default HotCRP sets the
  PHP memory limit to 128MB.

- Most HotCRP settings are assigned in the conference database’s Settings table.
  The Settings table can also override values in `conf/options.php`: a Settings
  record with name `opt.XXX` takes precedence over option `$Opt["XXX"]`.


Database access
---------------

Run `php batch/backupdb.php` at the shell prompt to back up the database.
This will write the database’s current structure and comments to the
standard output. As typically configured, HotCRP stores all paper
submissions in the database, so the backup file may be quite large.

Run `php batch/backupdb.php -r BACKUPFILE` at the shell prompt to restore the
database from a backup stored in `BACKUPFILE`.

Run `php batch/db.php` at the shell prompt to get a SQL command prompt for the
conference database.


Updates
-------

HotCRP code can be updated at any time without bringing down the site.
If you obtained the code from git, use `git pull`. if you obtained
the code from a tarball, copy the new version over your old code,
preserving `conf/options.php`. For instance, using GNU tar:

    % cd HOTCRPINSTALLATION
    % tar --strip=1 -xf ~/hotcrp-NEWVERSION.tar.gz


License
-------

HotCRP is available under the Click license, a BSD-like license. See the
LICENSE file for full license terms.


Authors
-------

Eddie Kohler, Harvard

* HotCRP is based on CRP, which was written by Dirk Grunwald,
  University of Colorado
* HotCRP’s banal is substantially modified from the original
  [banal by Geoff Voelker, UCSD](http://www.sysnet.ucsd.edu/sigops/banal/)
