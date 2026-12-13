# Contributing to FormFabricator

FormFabricator is a WordPress form plugin with a drag-and-drop builder, PDF generation and email delivery.

This file explains **the rules the code follows and why**. Code comments state a rule where it applies; the background
lives here. It is dev-only, like everything in `docs/` and `tools/`: the release build leaves it out of the package.

**Contents**

1. [Getting started](#getting-started)
2. [The non-negotiables](#the-non-negotiables)
3. [Directory layout](#directory-layout)
4. [Fields](#fields)
5. [Data storage](#data-storage)
6. [PDF system](#pdf-system)
7. [Coding rules](#coding-rules)
8. [Front-end assets](#front-end-assets)
9. [Tests](#tests)
10. [Security review](#security-review)
11. [Translations](#translations)

---

## Getting started

On a fresh clone, run `build -Setup` on Windows or `./build.sh --setup` on macOS and Linux (or menu item 3 of either).
It installs the Composer dev dependencies and, on Windows, downloads the throwaway test database for the integration
suite; on macOS and Linux, point `WP_TESTS_DB_*` at a database (see [Integration suite](#integration-suite)). Run
`npm install` once for the JS and E2E suites, then the setup again: it downloads the E2E suite's browsers.

| What | Command |
|---|---|
| Unit + perf tests | `composer test` |
| Integration tests (real WordPress + DB) | `php tools/integration.php`, or `composer test:integration` against a database you name |
| JS tests | `npm test` |
| E2E tests (Chromium, Firefox, WebKit) | `npm run test:e2e` (`php tools/e2e.php`) |
| Style linter (PSR-1/PSR-2) | `vendor/bin/phpcs` |
| Security linter | `vendor/bin/phpcs --standard=.phpcs-security.xml` |
| WordPress.org's review checks (escaping, nonces, sanitizing) | `vendor/bin/phpcs --standard=.phpcs-review.xml` |
| WordPress.org's Plugin Check on the last build | `php tools/plugincheck.php` |
| Dependency and tool updates, known vulnerabilities | `php tools/updates.php` |
| Regenerate the `.pot` | `php languages/make-pot.php` |
| Check the `.pot` is up to date | `php languages/make-pot.php --check` |
| What the translations need: new, untranslated and unused strings, an old `.mo` | `php tools/translations.php` |
| Compile a `.po` to `.mo` | `php languages/compile-mo.php languages/formfabricator-de_DE.po` |
| Release build (all gates) | `build -y` (Windows), `./build.sh -y` (macOS, Linux), or `php tools/build.php` |
| Offline release build | `build -SkipAudit`, `./build.sh --skip-audit`, or `php tools/build.php --skip-audit` |
| Publish the last build on WordPress.org | menu item 4 of `build`/`./build.sh`, or `php tools/svn-release.php` (`--dry-run` only prepares) |
| Make the plugin page's images again (icon, banner, screenshots) | `php tools/page-assets.php` |

### Dependency updates

`php tools/updates.php` lists newer versions of everything pinned here, and known vulnerabilities in the Composer and
npm packages, dev ones included. The release build runs it first and prints the list as its last lines, whether the
build passed or failed; CI shows it as warnings on the run's page.

- **It never fails a build**: a package published an hour ago must not stop a release. A vulnerability in a package that
  ships does, through the build's `composer audit` gate. What couldn't be reached is listed as unchecked. An offline
  build skips it.
- **An update that can't be taken yet** goes into `heldUpdates` in `tools/build-config.php`, with the first version the
  reason applies to. It is then listed apart. A Composer package's minor updates still show beside a held major one; of
  everything else the check sees only the newest release, so a hold also hides the releases below it.
- **It asks the npm registry itself**: `npm outdated` leaves out releases the local Node.js is too old for.

| What | How to update it |
|---|---|
| Composer packages | `composer update` |
| npm packages | `npm install -D <package>@latest` (`--save-exact` for Playwright and ALTCHA), then `npm audit fix` |
| ALTCHA | the npm package and `vendor/altcha/` together, with its VERSION file and THIRD-PARTY-NOTICES.txt; read its changelog for new defaults |
| Font Awesome | `assets/vendor/fontawesome/` as its VERSION file describes, `Assets::FONT_AWESOME_VERSION`, THIRD-PARTY-NOTICES.txt |
| WP-CLI, Plugin Check, MariaDB | version and SHA-256 together (`tools/plugincheck-lib.php`, `tools/testdb.php`) |
| GitHub Actions | the commit and the release in the comment behind it (`.github/workflows/tests.yml`) |

### Releasing on WordPress.org

WordPress.org hosts the plugin in Subversion (SVN), not git: `https://plugins.svn.wordpress.org/formfabricator`.
`trunk/` holds the newest release's files, `tags/<version>/` a frozen copy of each release (sites download the one
readme.txt's `Stable tag` names), and `assets/` the plugin page's banner, icon and screenshots, kept here in
`.wordpress-org/` (dev-only, never in the package). A release, in order:

1. Raise the version (`formfabricator.php` header and `FABRICATOR_FORMS_VERSION`, every file's `@version`,
   readme.txt's `Stable tag`, a changelog entry and an Upgrade Notice), and commit.
2. Run the full build (`build -y`): only a build that passed every gate gets published.
3. Publish it (menu item 4, or `php tools/svn-release.php`). It checks that the build is newer than the last commit,
   that nothing is uncommitted and that the versions agree, shows what changes on WordPress.org, and sends nothing
   until the version is typed as confirmation. A version already tagged is never sent again.

The page's images are made, not drawn: `php tools/page-assets.php` runs `tests/e2e/page-assets/` on the E2E site (a
Playwright project only that command starts) and writes them into `.wordpress-org/`. The icon and banner use the admin
menu's own icon; the four screenshots show a membership application with a SEPA mandate, its PDF (photographed in
Firefox's PDF viewer) and its verification, captioned in readme.txt's "Screenshots" section in the same order. Run it
again when those screens change, look at the images, and commit them.

It needs the `svn` command (TortoiseSVN with its command line client tools on Windows), and the SVN password set in
the wordpress.org profile under "Account & Security", which svn asks for once. Its working copy lives outside this
repository, beside the test database (`%LOCALAPPDATA%\FormFabricator\svn`, or `~/.cache/formfabricator/svn`).

The build is PHP (`tools/build.php`), the same on every system. `build.cmd` and `build.sh` only launch it; run without
arguments, they show a menu. What the package leaves out, keeps and checks is data in `tools/build-config.php`, which
the build, `languages/make-pot.php` and the font-trim test all read.

---

## The non-negotiables

The short version. Each point links to its full explanation.

1. **Never store submission data locally.** Submissions go to email and/or PDF only. → [Data storage](#data-storage)
2. **No HEREDOC/NOWDOC, anywhere.** WordPress.org rejects plugins that use them. → [Coding rules](#coding-rules)
3. **Exception messages are constant strings.** Details go in a `fabricator_log()` line. →
   [Coding rules](#exception-messages-are-constant-strings)
4. **Field classes never call each other.** Shared helpers go in `includes/Utils`. → [Fields](#fields)
5. **A field's PDF cell holds exactly its sealed value.** No labels, no boxes. → [PDF system](#pdf-system)
6. **Every scan over uploaded PDF bytes is single-pass, and measured.** →
   [Scanning untrusted PDF bytes](#scanning-untrusted-pdf-bytes)
7. **Front-end and server condition logic must agree.** → [JS suite](#js-suite)
8. **Comments explain what and why, never history.** → [Comments](#comments)
9. **Inputs and output pass where they are read and printed, without `phpcs:ignore`.** WordPress.org's reviewers
   honour no ignore comment and no custom helper. → [Request input and output](#request-input-and-output)
10. **An answer is recorded as typed, or refused.** Nothing in it is removed or replaced, so the browser refuses what
    the server's sanitizer would change. →
    [Answers are recorded as typed](#answers-are-recorded-as-typed)

---

## Directory layout

```
assets/                 CSS, JS front-end assets; assets/vendor/ holds the hand-vendored Font Awesome
includes/               PHP plugin source (Admin, Fields, Form, PDF, Utils)
includes/PDF/templates/ mPDF layout templates
includes/Utils/         shared helpers: Security/ (request guards, CAPTCHA, limits), Storage/ (files, locks,
                        options), Text/ (answers, sanitizers, signing time); Assets and Cast beside them
languages/              .pot (ships), German .po/.mo and the translation tools (don't ship)
vendor/                 Composer dependencies + the manually-vendored ALTCHA widget
formfabricator.php      plugin entry point
uninstall.php           cleanup on uninstall

docs/                   CONTRIBUTING.md, TESTING.md, HEADER-RENDERING.md (the PDF header builder), and
                        examples/: the example field to copy new fields from  (dev-only)
tests/                  the test suites and their phpunit*.xml.dist    (dev-only)
.wordpress-org/         the plugin page's banner, icon and screenshots, published as SVN assets/ (dev-only)
tools/                  the release build, the SVN release, its test database, the review sniffs, and
                        dev-assets/ (the form editor's perf overlay)   (dev-only)
build.cmd, build.sh     launchers for tools/build.php                  (dev-only)
```

Hand-vendored packages (ALTCHA, Font Awesome) carry a VERSION file: the npm release, its tarball integrity, how the
shipped files were derived, and a SHA-256 for each file. They are listed in `tools/build-config.php` (`handVendored`),
and the build refuses to package an edited, missing or unlisted file.

### How classes load

- Plugin classes load through Composer's PSR-4 map, in production and in the tests: `FabricatorForms\X\Y` lives in
  `includes/X/Y.php`.
- `Plugin::load()` loads only the field classes up front, because `FieldRegistry::registerDefaults()` discovers them
  among the declared classes.
- `includes/functions.php` is required explicitly (by `formfabricator.php` and the unit bootstrap), because it
  defines `fabricator_log()` and `fabricator_log_file()`, which no autoloader can find. Not through Composer's
  `autoload.files`: that would run it wherever `vendor/autoload.php` loads, before WordPress defines `ABSPATH`, and
  its `ABSPATH` guard would end the request.
- `Plugin` bootstraps: it loads the field classes and wires the hooks. Who may do what is `Capabilities`; the admin
  notices are `Admin\Notices`, the suggested privacy text `Admin\PrivacyPolicy`.

---

## Fields

A field's slug is what its `getType()` returns. That is the authoritative name; `FieldRegistry::FIELD_MAP` only
documents it.

| Group | Slugs |
|---|---|
| Text input | `text`, `textarea`, `email`, `name`, `phone`, `number`, `website` |
| Structured input | `address`, `date`, `time`, `currency` |
| Multiple choice | `select`, `radio`, `checkbox` |
| Files and drawing | `upload`, `signature` (canvas) |
| Scales | `rating`, `slider` |
| Consent and protection | `captcha` (ALTCHA or reCAPTCHA, see below), `consent`, `gdpr` |
| Layout | `html`, `group` (section), `pagebreak`, `page-header` |
| WordPress | `postdata` |
| Payment | `directdebit` (see below) |

**Field classes don't call each other.** A helper that several fields need goes in `includes/Utils`.

**"Hide label" hides it everywhere:** on the page, in the mail and in the PDF, for every field type and inside groups.
On the page only its look is hidden (`fabricator-visually-hidden`): a field needs a name for screen readers. An HTML
block, which has no control to name, leaves its hidden label out. Mapping keeps the label in the entry and marks it (`FieldRegistry::withHiddenLabel()`, `label_hidden`): mail and PDF
then show the answer without it, while the seal still records it and the verification page still names the answer.
Only the field's own entry (keyed by its id) is marked; entries a field adds under their own labels (a mandate's parts,
a signature's "Signed on") keep them.

**Errors reach screen readers and the keyboard** (front.js, the European Accessibility Act's concern). A field's error
slots are no live regions: after a failed submission, in the browser or from the server, the form's message area (its
one `role="alert"`) names the fields with an error, each a link to it, and the cursor goes to the first
(`reportErrors()`); a failed "Next" puts it in the page's first field with an error, and a page the visitor goes to
takes it to its top. Every control names the field's description and the error slots that concern it in
`aria-describedby`, and is `aria-invalid` while one holds a message (`syncFieldAria()`). The slots are watched, so a
field script that writes its own message (a mandate checks its IBAN on leaving the field) needs nothing more. A new
error slot uses one of the classes front.js watches (`ERROR_SLOTS`) and no `role`.

### Answers are recorded as typed

A changed answer is a different statement: a mandate's account holder with a character dropped, a declaration with
its `<` removed. So an answer is recorded exactly as the visitor typed it, only the spaces around it trimmed
(`BaseField::answer()`, `answers()`), and the IBAN and BIC formatted for reading. What can't be recorded as typed is
refused at its field, in the browser first (front.js `answerProblem()`) and again on the server
(`Utils\Text\AnswerText`, checked in FormProcessor for every field whose `typedAnswer()` is true):

- invalid UTF-8;
- control and invisible format characters (`\p{Cc}`, `\p{Cf}`, line and paragraph separators): direction controls,
  zero-width spaces, the soft hyphen. They change how text reads without showing, and a direction control can
  reorder text into a PDF marker (see [Text direction](#submitters-must-not-be-able-to-forge-structure)). The
  zero-width non-joiner and joiner (U+200C, U+200D) pass: they are typed and reorder nothing. A Persian keyboard
  writes the non-joiner; an emoji such as the family is man, U+200D, woman, U+200D, girl;
- line breaks and tabs outside a multi-line answer (`multilineAnswer()`, a textarea);
- what WordPress's sanitizer would change: `<`, `>`, and `%` followed by two hex digits (`%20`, `%AB`). The server
  reads every posted value through `sanitize_textarea_field()` (see below), which removes what reads as a tag, writes
  a lone `<` as `&lt;` and drops a percent code. `>` alone survives it, but goes with `<` so the rule is one a visitor
  can remember. A `%` on its own (`50%`, `50 % off`, `100%ige`) is kept. An address pasted into a Website field
  spells its non-ASCII characters as percent codes (`M%C3%BCnchen`); `WebsiteField.js` writes them back as the
  characters, visibly in the field, and leaves codes for ASCII characters (`%2F`, `%20`) to be refused;
- HTML character references (`&amp;`, `&#65;`): `esc_html()` leaves a reference as it is, so a page or an email would
  show the character it names instead of what was typed;
- while the form makes a PDF, a character no shipped font draws (`Generator::undrawableCharacter()`): the PDF would
  show a stand-in. The browser can't know the fonts, so only the server checks this, and only once the CAPTCHA
  passed: reading the fonts loads mPDF and its metrics (about 1 s and 26 MB the first time in a request).

Everything else, `&` and quotes included, is kept, and escaped wherever it is shown.

`FormProcessor::handle()` reads the answers with `map_deep(wp_unslash($_POST), 'sanitize_textarea_field')`, the form
WordPress.org's review asks for. That is safe because the sanitizer leaves alone every answer `AnswerText` accepts
(`AnswersAsTypedTest` checks it on random text), and front.js refuses the rest before sending: a visitor's answer is
refused, never changed. Only a request that skips front.js can have an answer changed instead. Values a visitor's
answer is compared with (an option's value, a rule's value) are saved as the plain text the browser posts
(`FormSanitizer::answerText()`: `sanitize_text_field()` writes `&` as `&amp;`), without `<`, `>` and percent codes,
which no posted value can hold unchanged.

**When something was signed or agreed to** is recorded one way (`Utils\Text\SigningTime`): the date in the site's date
format, then the time, both in UTC, from the server's clock when the form is sent. A site format that leaves out the
year, the month or the day (a custom `F j`) gives way to `Y-m-d`, so the record always names its day; the format is
judged by what it writes for a few test dates, not by its letters. A Signature field adds it as its own
entry (`<id>_signed`, label `signed_label`), the direct debit mandate as its date of signing, Consent and GDPR inside
their record. The PDF's metadata block shows its creation time the same way, and so does the layout editor's preview;
the seal keeps that time as `Generator::METADATA_DATE_FORMAT`, which the verifier parses.
A new HTML block starts with its label hidden.

### Direct Debit Mandate (`directdebit`)

A composite field: account details, account holder, a static creditor info block and a signature canvas.

- **One scheme per field**, picked by the admin:

  | Scheme | Account details |
  |---|---|
  | SEPA | masked IBAN; BIC only for IBANs from outside the EEA (`SEPA_NON_EEA`) |
  | Bacs | sort code + account number |
  | ACH | routing number + account number + account type |

- **Wording.** Each scheme has its own title, text, note and creditor settings. Every text the mandate shows is a
  setting, with the scheme's wording as the default. The builder's General tab holds what the mandate says and
  collects (`getGeneralSchema()`); every label is in the Advanced tab (`getAdvancedSchema()`), shown only while the
  scheme or switch it belongs to is on.
  - Only SEPA ships default mandate wording. Bacs and ACH texts are the creditor's to enter.
  - A mandate without wording shows a notice and takes no details.
- **Validation.** Account details are checked offline. SEPA accepts only the countries in
  `DirectDebitField::SEPA_COUNTRIES`: the IBAN codes from the EPC's list EPC409-09, currently v8.0. Update the constant
  when the EPC updates the list.
- **Optional mandates are all or nothing:** either untouched, or complete and signed.
- **Optional mandate elements.** Elements a form usually collects in its own fields (the debtor's address, the place
  of signing) are asked for inside the mandate only when switched on (`DEBTOR_EXTRAS`); once on, they belong to the
  all-or-nothing rule. The date of signing is always recorded. The creditor's name and address and the
  payment type are shown and recorded when set. `DirectDebitField::parts()` is the one list of inputs that rendering,
  checking, recording and the condition value follow.
- **Mandate reference:** either the admin's own text (such as "Your membership number") or generated per mandate
  (`ref_mode`).

### Signature (`signature`)

A drawing pad, or the name typed instead (`BaseField::isTypedSignature()`), recorded with when it was signed
(`<id>_signed`, see above). Like the direct debit mandate, it can carry a text above it and ask for its place:

- **A box, as the mandate's.** Every signature sits in the mandate's box style on the page, and a given one is
  recorded between a start and an end entry (`signature_part`), which the PDF and the mail draw as a titled box
  (`BaseField::framePart()`). The box's title is `signature_title`, else the field's label (none when the label is
  hidden); a label that heads the box is marked `label_hidden` on the signature's own entry, so it isn't named twice.
- **Text above the signature** (`signature_title`, `signature_text`, `signature_note`): shown above the pad, each when
  set. The start entry records the text and fine print, sealed and compared like any answer (`includeValueInSeal()`
  takes the entry); without them it is empty.
- **Place of signing** (`signing_place`, label `place_label`): once switched on, needed with a signature, as in the
  mandate; recorded as `<id>_place`. It posts under `<id>-place`, beside the pad's own input, so a condition still
  reads the signature alone; `extractValue()` returns `['sig' => …, 'place' => …]`. Its message has a slot of its own
  (`fabricator-signature-place-error`): front.js writes a field's message into the field's first
  `.fabricator-field-error`, which stays the pad's.
- An optional signature left empty records `[No entry]` alone: no text, time or place around it.

### Group (`group`)

Its children render and record as top-level fields; the group itself records nothing, unless it is **shown as a box**
(`boxed`, off by default). Then it takes the mandate's box style on the page, headed by its label (none when the label
is hidden), and records a start and an end entry around its children (`group_part`, `BaseField::framePart()`), which
the PDF and the mail draw as a titled box. A box inside it (a mandate, a signature) nests in it. A group whose children
are all hidden records no box.

### CAPTCHA (`captcha`)

One provider per field, picked by the admin:

- **ALTCHA** (the default; also what a field without the setting reads as). A proof-of-work check with no third
  party. The widget is `vendor/altcha/`, an unmodified npm release pinned by its `VERSION` file. The
  server side is `Utils\Security\Altcha`: it signs each challenge with a secret derived from the site's salts, and checks an
  answer with two HMACs (no key is derived again). Each challenge counts once (`SingleUseToken`).
  `tests/js/altcha.test.js` checks the server against ALTCHA's own solver and verifier, from the npm dev dependency
  of the same version. Update both together.
- **reCAPTCHA v2.** The script loads from Google only after the visitor clicks; the server asks `siteverify`.

---

## Data storage

**No form submission data is ever stored locally.** All data goes to email and/or PDF only.

- There are no custom database tables for entries.
- Every file the plugin writes is in `uploads/formfabricator/` (`Utils\Storage\PrivateDir`), hardened by `SecureDir`. Nothing
  goes to the system temp dir, which other accounts on the server may share.

  ```
  pdf/<submission>/      mPDF's temp dir for the submission: first pass, final PDF, mPDF's image copies
  mail/<submission>/     the uploads as mail attachments, one subfolder per file
  mpdf-cache/            mPDF's font metrics, shared (nothing in them comes from a submission)
  verfiles/, verimages/  the verification page's copies (VerifierCleanup)
  ```

- A submission's folders share one random name per request (`PrivateDir::forSubmission()`). Each one's removal is
  registered the moment it exists (a shutdown function, which also runs after a memory or time fatal). Files holding
  submission data are also deleted as soon as they have been read.
- Nothing is stored locally, so a notification is never sent without what it should carry: when the PDF or an upload
  can't be written (uploads not writable, disk full), the submission stops before the first email and the visitor is
  asked to try again (`MailSender::deliveryFailed()`).
- A failed delivery leaves a record for the admin notice, one per form: when, how often and what failed, never an
  address or an answer (`MailSender::failureRecords()`, shown by `Notices::maybeWarnMailFailures()`). Only that form's
  next delivered submission removes it, so a form that delivers can't hide one that keeps failing. Dismissing the notice
  clears it only for an administrator; any other form manager just stops seeing it until a newer failure (a per-site
  user option), so no one can hide a loss from the administrators. Without the record, a mail setup that keeps failing
  would lose every submission with only the server log saying so. A notification's Sender tab can send a test email
  to the admin's own address (`MailSender::sendTest()`), five per user every five minutes: each is a real email, and a
  used-up sending quota would stop the notifications too.
- Uninstall removes the plugin's folder with PHP's own calls, not WP_Filesystem: PHP's user made every file in it, and
  WP_Filesystem may need FTP credentials an uninstall can't ask for.
- An hourly sweep, run from submissions as well as WP-Cron (`Plugin::sweepIfDue()`), removes the submission folders a
  killed request left behind. Deactivation ends that sweep, so it sweeps once more, leaving anything changed in the last
  ten minutes: a submission may still be sending it. Uninstall removes the whole folder, on every site.
- mPDF keeps its font cache in its temp dir and can't be told otherwise, so each submission's temp dir gets the shared
  metrics as hard links (copies where links fail) before the PDF, and new metrics are moved back after
  (`PrivateDir::linkFontCache()`, `shareFontCache()`). mPDF replaces a cache file by renaming a new one over it, so it
  never writes through a link.
- Log lines never carry a visitor's file name, alone or inside a path: `fabricator_log_file()` stands in for it (a short
  hash and the extension). The debug log is kept indefinitely, often in a web-readable folder.

---

## PDF system

### Overview

PDF generation lives in `includes/PDF/`.

| Part | Role |
|---|---|
| `Generator.php` | Builds the PDF with mPDF, using `templates/layout.php` |
| `HashSeal.php` | Signs (seals) each document |
| `PdfUtils.php` + `GuardedPdfParser.php` | Read a PDF back for the verification page |
| `includes/Form/MailSender.php` | Sends the mail; the generator reaches it through the `fabricator_forms_submission` action |

### How the seal is checked

The generator wraps each field's PDF cell in invisible **field markers**. The verifier compares the text between the
markers with the value stored in the seal.

- **A cell holds exactly its sealed value, nothing else.** That is `pdfData()`'s `cell_html`. Labels, titles and boxes
  go outside it: in the label row, or, for a titled box around a group of fields (like the direct debit mandate), via
  `PdfDescriptor::opensFrame()` / `closesFrame()`. The entries that open and close such a box say so in
  `BaseField::framePart()`, which the mail follows too: there the box is a bordered one-cell table.
  `tests/Integration/PDF/SealRoundTripTest.php` verifies a real PDF for each case.
- **Hiding is not redacting.** The seal carries every answer, including those the PDF Layout hides ("Signatures &
  Uploads", "Form fields"), each flagged `shown` true or false. The verifier pairs only the shown answers with the
  PDF's field markers, in order. A hidden field has no markers.
- **The PDF draws exactly what the seal records.** The verifier reads the text back with pdfparser, so the generator
  writes only text that reads back as itself (`Generator::drawableText()`, applied to the values both the PDF and the
  seal are made from; the mail keeps what was sent). A typed answer never needs it: one holding a character the PDF
  can't draw is refused (see [Answers are recorded as typed](#answers-are-recorded-as-typed)). The seal holds a value
  as the PDF shows it, `<` and line breaks included; only an HTML block's markup is sealed as its text.
  For the texts the site sets:
  - A character no shipped font draws becomes U+FFFD, or its plain form ("𝔏" as "L") when that can be drawn.
    FreeSerif.ttf, then Quivira.otf, draw what the layout font lacks (`Generator::FALLBACK_FONTS`), but only below
    U+FFFF: beyond it, mPDF's text doesn't read back.
  - Ligatures and glyph composition are off for the whole document (`layout.php`): they read back as other characters.
  - pdfparser unescapes string bytes twice, so a character ending in byte 0x5C before one from U+2000–U+20FF or
    U+2800–U+29FF (starting with byte 0x20, 0x28 or 0x29: a space or a parenthesis) gets an invisible U+034F between
    them (`separateEscapePairs()`).
  - The seal is written in lines of `SEAL_LINE_CHARS`, without ligatures.
  - The verifier compares a field's text without whitespace (`VerificationPage::comparableText()`): pdfparser loses
    a space at a line wrap and adds one at a font switch. With the intl extension, Unicode normalization also sorts
    combining marks across a lost space, so the text is normalized again once the spaces are gone. CI runs with intl,
    a local run usually without: both paths get tested.
- **One shared size cap.** Generator and verifier both use `HashSeal::MAX_SEAL_BLOCK_BYTES`, so the verifier never
  refuses a genuine PDF.
- **Names are read as spelled.** A viewer decodes `#xx` escapes in names (`/Ann#6Fts` is `/Annots`); the checks
  don't. mPDF spells every name this plugin's PDFs use plainly, so a file with an escaped name anywhere in its syntax
  fails (`PdfUtils::escapedName()`). Finding a key means finding a name token (`PdfUtils::nameTokens()`), not its
  spelling inside a string, such as a link's address.

### Submitters must not be able to forge structure

The verifier reads the document's structure from bytes that a submitter partly controls: their typed answers and their
uploaded images. Neither may carry structure.

- **Typed answers.** An answer that contains a field marker or seal delimiter, either as typed or after the verifier's
  normalization (`PdfUtils::normalizeText()`, shared by both sides), is refused at its field
  (`PdfUtils::reservedMarker()`, checked in FormProcessor).
- **Text direction.** mPDF lays text out by the Unicode bidi algorithm. The explicit controls (U+202A–U+202E,
  U+2066–U+2069) can reverse Latin text into a marker, so an answer holding one is refused (`Utils\Text\AnswerText`); an
  upload's file name has them removed (`PdfUtils::stripBidiControls()`). Without them, in the left-to-right paragraphs
  the PDF uses, no reordering can assemble a marker. A right-to-left PDF layout would need this argument made again.
- **Mail markers.** A notification can add automation markers: every answer its email lists stands between
  `[FABRICATOR_FIELD_<id>]` and `[FABRICATOR_FIELD_END]` (`MailSender::FIELD_MARKER`), for a mail parser. While an
  enabled notification of the form does, an answer containing `[FABRICATOR_FIELD_` is refused at its field
  (`MailSender::marksAnswers()`, checked in FormProcessor). Upload file names can't carry one: `sanitize_file_name()`
  removes the brackets. The check reads the answer as the mail shows it, entities decoded and case ignored:
  `esc_html()` keeps references such as `&#91;`, which a mail program reads as `[` (a typed answer holding one is
  refused anyway, see [Answers are recorded as typed](#answers-are-recorded-as-typed)).
  An answer made of parts (an expanded Name or Address, a range slider, Post data) is marked part by part on its one
  line: an empty `<id>_begin` pair, a pair per enabled part (`<id>_<sub-field key>`, empty when the part is), an empty
  `<id>_end` pair, none nested. The parts ride on the entry (`BaseField::withMarkerParts()`, from the same
  `shownParts()` that `map()` joins); the seal and the PDF read `value` only, and an unmarked mail is unchanged.
- **Image data.** An image is the uploader's own file. Any count or scan of structure over raw bytes (`%%EOF`, seal
  blocks, `/Type`, `/BaseFont`, page objects, seal markers in streams), by the generator as by the verifier, skips
  image stream data (`PdfUtils::imageStreamSpans()`,
  `countOutsideImageData()`). Object headers inside image data are no objects: every object reader finds headers with
  `PdfUtils::finderOutsideImageData()`.

### Seal keys

**The constant decides.** When `FABRICATOR_SEAL_MASTER_KEY` is defined, every stored seal key is encrypted. Whether
encryption applies is decided by the constant, not by a storage option, because the same database write that could
plant a key could also flip an option.

- `HashSeal::decryptKey()` refuses an unencrypted key: only a direct database write can have put it there.
- Rotation retires a key exactly as stored. It never encrypts an unencrypted key into a trusted one.

**Upgrading with the constant already set.** Only the unencrypted keys the admin explicitly ticks get encrypted
(`HashSeal::unencryptedKeys()`, `encryptExistingKeys($only)`). Each key is shown by its `HashSeal::keyFingerprint()`
(128 bits; a UUID is only a label), and the key backup file carries the fingerprint too.

**Keys are bound to their record.** An encrypted key is bound to its slot, UUID, status and "compromised" flag as
AES-GCM associated data (`HashSeal::keyAad()`).

- A key moved to another slot is re-encrypted for the new one (that is what rotation does).
- An edited record decrypts to nothing, never to a trusted key.
- A retired key's old active record, copied back whole, still decrypts in the active slot. The live active key is never
  in the history, so an active UUID found there is neither used nor trusted as active (`HashSeal::isRetiredUuid()`);
  its history entry decides. Restoring the whole database restores its keys too, which no check can tell.

**The right master key.** A check value encrypted under the master key (`HashSeal::masterKeyMatches()`) tells a damaged
record from a wrong `FABRICATOR_SEAL_MASTER_KEY`. Rotation moves an unreadable record into the history as stored; under
the wrong master key that would bury a key the right one could still read, so every key write refuses
(a `\RuntimeException` with the code `HashSeal::WRONG_MASTER_KEY`) until the admin puts the right one back or confirms
it lost.

### Scanning untrusted PDF bytes

**Every scan over uploaded PDF bytes must be provably single-pass.**

#### Why

- **Time.** `strpos()` or `preg_match()` with a start offset scans to the end of the file when there is no match. Doing
  that once per object or per stream is quadratic, and the uploader decides how many objects there are.
- **Memory.** `preg_match_all()` with `PREG_OFFSET_CAPTURE` over a whole file costs several times the file's size in
  memory. That is more than `MemoryBudget` reserves, so a clean refusal turns into a PHP memory fatal.

#### Rules (in `PdfUtils` and the verifier)

1. **Only move forward.** Walk with a cursor that never goes back (`PdfUtils::nextStreamBody()` is the pattern), or
   loop `preg_match(..., $pos)` where `$pos` strictly advances.
2. **Never index every match in the file.** Yield results instead. `streamBodies()` is a `Generator` for exactly this
   reason.
3. **Latch "not found".** If a needle is absent once (no `endstream` ahead, no `endobj` ahead), it is absent for every
   later offset too. Stop instead of searching again.
4. **Read dictionary keys from the dictionary only** (the bytes before `stream`), never from the whole object. Image
   data can contain any bytes, including every key name.
5. **Measure before claiming a fix.** See [Proving a scan is fixed](#proving-a-scan-is-fixed).

#### Tools in `PdfUtils`

| Tool | Use it for |
|---|---|
| `nextAt($haystack, $needle, $offset, $cache)` | Any per-object or per-marker search, instead of a bare `strpos()`. Always returns exactly what `strpos()` would; reuses the last hit while it still lies ahead and remembers "none". |
| `objectDefinitionIndex()` + `definitionFromIndex()` | Resolving object references. Finds every object's last definition in one pass, then answers in O(1), exactly as `lastObjectDefinition()` would. One whole-file search per reference costs "references × file size", and the uploader picks the number of references. |
| `MAX_OBJECTS` + `declaredObjectCount()` | The ceiling. The verifier refuses a file above it before indexing anything, counting object headers outside image data (an uploaded image must not get a genuine PDF refused). Every index that grows with attacker-chosen counts (objects, references, names) is held to it or throws `LengthException('Too many objects…')`, which the verifier maps to its refusal message. pdfparser builds one object per cross-reference entry, wherever it points, so `GuardedRawDataParser` counts the entries of every table and xref stream as pdfparser reads them, and the sections it follows (`MAX_XREF_SECTIONS`). A PDF from this plugin holds a few thousand objects at most. |

#### Proving a scan is fixed

`tests/Perf/PdfScanPerfTest.php` feeds the scanners pathological shapes and asserts both wall time and peak memory:

- many objects with no streams
- many tiny streams
- a file of bare `stream` keywords
- no `endstream` at all

When you fix a scan, add the new shape there and **check that it fails against the unfixed code**. Time is asserted as
a growth exponent (see `tests/Support/Measure.php`), so the shape must be one where the old version really is
quadratic.

---

## Coding rules

### No HEREDOC/NOWDOC

WordPress.org rejects hosted plugins that use HEREDOC/NOWDOC syntax, because its code sniffers can't verify escaping
inside them. **This is an absolute rule, not a style preference.**

Instead:

- **Field CSS/JS goes in its own file, and is never inlined.** A field names its files by path:
  `styleAsset()`, `clientInitAsset()`, `clientEmptyCheckAsset()` and the `asset` of each `getClientValidation()` rule.
  `Assets::frontFieldAssets()` collects them, and the page enqueues them as files: WordPress.org's review accepts no
  escaping function for CSS or JS code, so no field code reaches `wp_add_inline_style()`/`wp_add_inline_script()`,
  not even a one-line function.
  - Location: `assets/css/fields/` or `assets/js/fields/`.
  - Name: after the class, e.g. `UploadField.css`.
  - Several assets for one class (multiple validation rules, an empty-check function): add the rule or purpose as a
    suffix, e.g. `DirectDebitField.iban.js`, `DirectDebitField.debit-bic.js`.
  - A script registers one function, under the key its field declares, in the global front.js reads:
    `window.FabricatorFieldInits[type]`, `FabricatorEmptyChecks[type]` or `FabricatorValidators[rule]`
    (`window.X = window.X || {};` first). `registry.test.js` checks each file registers exactly that, and that every
    file in `assets/js/fields/` is declared by a field.
  - Bonus: real syntax highlighting and linting instead of a PHP string.
- **Other multi-line text that must live in PHP** (such as `SecureDir::WEB_CONFIG`) is built from concatenated strings.

### Request input and output

WordPress.org's reviewers scan the plugin with checks that honour no `phpcs:ignore` and know no custom sanitizer or
guard: a nonce check, a sanitizer or an escape counts only where the input is read or the output printed, in a form
WPCS recognises. `.phpcs-review.xml` runs exactly that, and the release fails on any finding but the few named in
`tools/build-config.php` (`reviewExceptions`, each with the reason the review gets).

- **An AJAX handler** checks the capability (`AjaxGuard::capability()`), then the nonce with `check_ajax_referer()` or
  `wp_verify_nonce()` written in the handler, before it reads any input. A nonce bound to an id reads the id inside the
  check (`check_ajax_referer('…_' . absint(wp_unslash($_POST['form_id'])), …)`). Models and `HashSeal` read no request.
- **An input** is read as `isset($_POST[k]) ? sanitize_*(wp_unslash($_POST[k])) : default`, the sanitizer directly
  around `wp_unslash()`. A type guard goes in the condition (`is_string($_POST[k] ?? null)`), never between sanitizer
  and input. An array is read with `map_deep(wp_unslash(…), 'sanitize_…')`; JSON that may hold markup is sent
  base64-encoded and read as `base64_decode(sanitize_text_field(wp_unslash(…)))`, then sanitized value by value.
- **A field never reads the request.** `FormProcessor::handle()` verifies the nonce, reads `$_POST` once through
  `map_deep(wp_unslash(…), 'sanitize_textarea_field')` (which changes no answer the browser lets through, see
  [Answers are recorded as typed](#answers-are-recorded-as-typed)) and the file entries part by part, and hands
  both to every `extractValue($field_id, $post, $files)`, which reads its value with `answer()`/`answers()` (a value
  the site or the browser makes, such as a CAPTCHA token, with its sanitizer) and never unslashes again.
- **Output** is escaped as it is printed. Markup built elsewhere is printed through `wp_kses()` with an allowlist of its
  own (`FormList::rowAllowedHtml()`, `fabricator_verifier_allowed_html()`), checked complete by `EscapedHtmlTest`. The
  verifier's report is never printed: its stages append to a string, which the AJAX handler sanitizes once and sends as
  JSON. A shortcode returns its markup; a template captured with `ob_start()` joins pre-built markup by concatenation.
- **Markup built in a string is escaped where each value is concatenated**, never into a variable first
  (`'placeholder="' . esc_attr($placeholder) . '"'`, not `$ph = esc_attr(…)` and `'placeholder="' . $ph . '"'`). A
  shortcode returns it and nothing filters it again, so the concatenation is its print. Fixed pieces stand as literal
  ternaries (`($required ? ' required' : '')`) or core's `checked()`/`selected()`. A piece of markup built the same way
  is joined in by a name that says so: `$…_html`, `…Html()`, `render…()`, a closure under such a name or array key
  (`$layout['field_html']()`) or a `…_HTML` constant where text goes; `$…_attrs`, `…Attrs()`/`…Attributes()` for a
  tag's attributes, each escaped where it was built. Whatever is appended to such a variable (or to the verifier's
  report) is checked as text in it, tag or no tag; a template's `ob_get_clean()` counts as markup, since everything it
  printed passed the print rule. Rich text an admin set
  (consent, mandate, signature texts) is printed through `wp_kses()` with `HtmlSanitizer::allowedTags()`. Markup is
  concatenated, not built with `sprintf()`.
- **Admin pages** read which page they are from `$plugin_page`, not `$_GET['page']`. The form editor reads which form
  to open from its link (`?form_id=`, as WordPress's `post.php?post=`): a named review exception.

### Exception messages are constant strings

The security gate treats a concatenated exception message as unescaped output. Throw with a constant message and put
the details in a `fabricator_log()` line beside the throw.

### Comments

A comment says **what the code does and why it has to be that way**. How the code used to look, which bug a line fixed
and in which version belong in the commit message, not in the code.

---

## Front-end assets

- Files in `assets/js/` are served directly. There is no build step unless one is explicitly added.
- Prefer a lightweight JS solution over a heavy framework.
- **A drag follows only the pointer that started it.** A pointer-event drag remembers its `pointerId`, ignores every
  other pointer until it ends, ends on `pointercancel` as on `pointerup`, and its handle has `touch-action: none`: a
  second finger or a scroll otherwise leaves the dragged row outside its list. Each one has a two-finger test.

### Design decisions

These are known, accepted trade-offs.

**Form selections.** A form selection (`FormSelectList`) renders every listed form (up to 200) on each page view and
shows one at a time. Switching is instant and the page stays cacheable.

**Every field type's files on every form page.** `Assets::ensureFrontAssets()` enqueues every field type's
stylesheet and scripts (about 20 and 40 small files) on any page that renders a form, whether or not the form uses
those fields.

- They are cached like any file, and the page needs to know nothing about its forms' fields, so every placement works
  alike: the stylesheets depend on front.css and the scripts come before front.js, so they print wherever those do
  (in the head when the shortcode is found in the post, else in the footer: widgets, block templates, page builders).
- Loading only the types a page's forms use would need each placement to find its forms before `wp_head`.

---

## Tests

### The suites at a glance

| Suite | Command | Loads WordPress? | Release gate in the build | CI |
|---|---|---|---|---|
| `unit` + `perf` | `composer test` | No (Brain Monkey stubs) | Yes | PHP 8.1–8.6; 8.1 skips `perf` |
| `integration` | `composer test:integration` | Yes, real WordPress + DB | Yes, single site and multisite, and its `package` group against the release zip | PHP 8.1, 8.3, 8.5 and 8.6, single site and multisite, against a MySQL 8 service |
| JS | `npm test` | No (jsdom) | Yes | Node 22 and 24 |
| E2E | `npm run test:e2e` | Yes, a real site served by `php -S` | Yes, against the release zip | Chromium (the runner's Chrome), Firefox, WebKit |

The PHP 8.1 job skips `perf` because `memory_reset_peak_usage()` needs PHP 8.2+. The phpcs gates and the `.pot` check
run in a job of their own on PHP 8.3. `php -l`, `composer audit` and the package build run only in the release build.

### Unit and perf suites

Configured in `tests/phpunit.xml.dist`, tests in `tests/`. WordPress functions are stubbed per test with Brain Monkey.
`tests/Support/FakeWordPress.php` is an in-memory options/transients/cron/`$wpdb` for the stateful helpers (HashSeal,
OptionMutex, VerifierCleanup).

**Principles**

- **Test the real code.** When the logic is a private step of a large class, call it through `Support\Reflect` rather
  than copying the regex into the test. A copied oracle keeps passing after the production code changes.
- **Pin rewrites with the old implementation.** A test that pins a rewrite keeps the old implementation as a reference
  oracle and compares both on random input (`StreamScanTest`, `ObjectIndexTest`, `VerifierScansTest`). Seed with
  `mt_srand()` so a failing case reproduces.
- **One deliberate difference, at most.** An oracle may differ from the code it pins in one deliberate way, named in the
  test's docblock and exercised by the generated input. Examples: in `StreamScanTest`, a stray `endstream` opens
  nothing; in `ObjectIndexTest`, an object ends at the next header.
- **Don't stub what needs real WordPress.** Anything that depends on `wp_kses`, `wp_mail`, capabilities, uninstall or
  multisite belongs in the integration suite, not in more stubs.

### Integration suite

Configured in `tests/phpunit-integration.xml.dist`, tests in `tests/Integration/`.

**What it runs against**

- Real WordPress from `vendor/roots/wordpress-no-content`, plus the core test library `wp-phpunit/wp-phpunit`.
- A MySQL/MariaDB database whose tables it recreates. Configure it with these environment variables:

  | Variable | Default |
  |---|---|
  | `WP_TESTS_DB_HOST` | `127.0.0.1` |
  | `WP_TESTS_DB_NAME` | `wordpress_test` |
  | `WP_TESTS_DB_USER` | `root` |
  | `WP_TESTS_DB_PASSWORD` | `root` |

- `WP_MULTISITE=1` runs it as a network.
- Runs side by side need their own tables and uploads: `FABRICATOR_TESTS_TABLE_PREFIX` (default `wptests_`) and
  `FABRICATOR_TESTS_CONTENT_DIR` (default WordPress's own `wp-content`). The release build sets both for each of its
  runs, which it starts at the same time once the zip is verified: the suite as a single site and as a network, the
  `package` group, the E2E suite once per browser and Plugin Check, each on a site of its own (see [E2E suite](#e2e-suite)
  and [Plugin Check](#plugin-check)). They
  take as long as the slowest of them, not all in a row. The quick gates (lint, unit, perf, JS) run before, one by one: the perf
  tests measure time and need the machine to themselves.

**The database during a build** (`tools/testdb.php`):

- A server named by `WP_TESTS_DB_HOST` (and `_NAME`, `_USER`, `_PASSWORD`) is used on any system: a local MySQL or
  MariaDB, or a container (`docker run -d -p 3306:3306 -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=wordpress_test
  mariadb:11.4`, then `WP_TESTS_DB_HOST=127.0.0.1:3306`). Every table in that database is dropped.
- Otherwise, on Windows, a throwaway portable MariaDB: downloaded once (pinned SHA-256) into
  `%LOCALAPPDATA%\FormFabricator\test-db` (about 100 MB), and started only for that step.
- On macOS and Linux MariaDB publishes no portable build to pin, so a full build without a named server stops and says
  how to provide one.
- An offline build (`--skip-audit`) without a database skips the suite with a warning.

**Local PHP setup.** PHP needs `mysqli` in the child process that installs WordPress too, so enable it through
`php.ini` or `PHP_INI_SCAN_DIR`, not `-d`. The build does the latter when `php.ini` doesn't load it.

**Writing tests**

- **Base classes.** Extend `Integration\TestCase` or `Integration\AjaxTestCase`, never `WP_UnitTestCase` directly.
  WordPress's test library assumes PHPUnit 9; `Support\PhpUnit10Compat` replaces the one method that breaks on
  PHPUnit 10. The polyfills stay on 2.x, the last line that supports PHPUnit 10.
- **Submissions** go through the real AJAX action. `AjaxTestCase::submit()` posts with a nonce and a fresh one-time
  token, just as front.js does. Mail lands in WordPress's MockPHPMailer; read it with `sentMail()`.
- **Admin actions** go through `AjaxTestCase::ajax()`, which reads the *first* response sent. Several handlers wrap
  `wp_send_json_success()` in a catch-all that, under a test's throwing `wp_die()` handler, catches its own exit and
  answers a second time.
- **Uploads.** The bootstrap loads `tests/Support/namespace-overrides.php`, where `is_uploaded_file()` accepts exactly
  the temp files a test lists in `Support\Overrides::$uploadedFiles` (reset after every test). Uploads therefore go
  through the real submission and verifier handlers.
- **Built-ins a test cannot reach otherwise**, in the same file and reset the same way:
  - `function_exists()` (in `FabricatorForms\Admin` and `\PDF`) denies the functions in `Overrides::$missingFunctions`,
    as a PHP built without openssl would.
  - `register_shutdown_function()` (in `FabricatorForms\Form` and `\Utils\Storage`) holds the callbacks back while
    `Overrides::$shutdownFunctions` is an array; `Overrides::runShutdownFunctions()` then plays the end of the request.
    Callbacks a test never ran go to PHP at reset, so nothing they remove outlives the run.
  - An override catches only unqualified calls in its namespace: `\function_exists()` in the plugin bypasses it, and a
    class moved to another namespace needs its override moved too.
- **Constants and `WP_DEBUG`.** A test that needs `FABRICATOR_SEAL_MASTER_KEY` defined, or `WP_DEBUG` off
  (`FABRICATOR_TESTS_WP_DEBUG=0`, read by `wp-tests-config.php`), runs with `#[RunInSeparateProcess]`, so no later test
  sees the constant. The bootstrap sets `WP_TESTS_SKIP_INSTALL=1` after installing, so the child process reuses the
  tables instead of dropping them.
- **No request reaches wordpress.org.** The bootstrap answers every request to it with an empty 503, which WordPress
  takes quietly: its update checks (on `admin_init`, from cron) otherwise warn when the network is down, and a warning
  fails the run (`UpdateCheckTest`).
- **Outgoing HTTP from mPDF.** mPDF fetches URLs with its own curl, which `pre_http_request` doesn't see.
  `Support\RequestRecorder` is a local HTTP server that logs what reaches it. It answers immediately; a silent listener
  would leave mPDF waiting forever. Given a document root, it serves the files there, as the site's own web server.
- **Uninstall.** `uninstall.php` declares a global function, so `UninstallTest` must stay the only test that includes
  it. It includes the loaded plugin's copy (`FABRICATOR_FORMS_PATH`).
- **The `package` group.** The release build runs the classes marked `#[Group('package')]` once more, against the plugin
  unpacked from the zip it just verified (`FABRICATOR_TESTS_PACKAGE`, `Support\Package`): the plugin's classes, its
  libraries and its trimmed fonts then load from the package. `PackageTest` fails if they don't. A test in that group
  reads the plugin's files through `FABRICATOR_FORMS_PATH`, never the repository's, and builds PDFs only with fonts the
  build keeps (`tools/build-config.php`). Run it by hand with `FABRICATOR_TESTS_PACKAGE=build/formfabricator` (the
  folder, or the zip when PHP has the zip extension) and `--group package`.
- `Fields\FieldBehaviourTest` is the former WP_DEBUG field test page, ported check for check.

### JS suite

Tests in `tests/js/`, run with Node's built-in `node:test` and jsdom. Dev-only; nothing ships.

**How it works.** `tests/js/build-fixture.php` first writes out what the PHP side hands front.js:
`Assets::frontLocalization()`, `Assets::frontFieldAssets()` and real `FormRenderer` markup. Each test then loads the
real `assets/js/front.js` into a fresh jsdom page.

`Assets::frontFieldAssets()` is the **one** list of the field files. Production, the builder's preview and the test
fixture all use it, and `support/page.js` runs its scripts before front.js, as a page does. Don't list them anywhere
else.

A test that needs the server's answer to what a script produced at test time runs PHP itself:
`builder-conditions.test.js` hands the form the builder saved to `tests/js/render-form.php`, which runs the save's
`FormSanitizer::sanitizeFields()`, `FormRenderer` and `FormProcessor::resolveVisibility()` on it.

#### Front-end and server must agree on conditions

Conditional logic runs twice: in front.js while the user fills in the form, and in FormProcessor when the form is
submitted. Both sides must reach the same result.

- **Parity test.** `condition-parity.test.js` checks front.js's condition logic against
  `ConditionRule::holds()` on every case the fixture lists, and whole cascades against
  `FormProcessor::resolveVisibility()`. A change to either side must keep them agreeing. Add new edge values to the
  fixture.
- **Hidden fields read as empty.** `BaseField::hiddenConditionValue()` returns `[]` for fields whose inputs are
  checkboxes under their own id, and `''` otherwise. A new field type that renders checkboxes named after its id
  overrides `hiddenConditionValue()`.
- **Hidden fields are never validated or required**, Consent, GDPR and CAPTCHA included.
- **Passes.** Evaluation starts from "all visible" and repeats until nothing changes, capped by
  `FormProcessor::MAX_CONDITION_PASSES` and front.js's `MAX_PASSES`. **The two caps must stay equal.**
- **What a rule reads from a field** is `BaseField::conditionValue()` on the server and `getFieldValue()` in front.js.
  They must agree on the real markup:

  | Inputs | Read as |
  |---|---|
  | named `id` or `id[]` | the posted value |
  | named `id[key]` (expanded Name/Address, Direct Debit, range slider, Post data) | the non-empty values in render order, joined by a space (`joinedSubValues()`; `_` keys skipped) |
  | file input | the number of files |
  | CAPTCHA | its answer: ALTCHA's payload (posted under the id) or reCAPTCHA's token |

  A new field type whose inputs aren't named after its id overrides `conditionValue()` and gets a case in
  build-fixture.php's `$compositeCases`.
- **Text is compared as the server reads it**: as typed, trimmed by PHP's `trim()` (front.js `phpTrim()`, not
  `String.prototype.trim()`, which also removes U+FEFF). The fixture records the real fields' `extractValue()`.
- **The browser refuses what the server refuses.** front.js's `answerProblem()` is checked against `Utils\Text\AnswerText`
  on the fixture's `answerText` cases (`validate-page.test.js`).

#### Admin scripts

The admin scripts load in `support/admin-page.js` with what WordPress hands them, from the same fixture:
`FormEditor::render()`'s markup and `builderI18n()` for the builder, and `FormList::render()`,
`FormSelectList::render()`, `FormSettings::renderSettingsPage()`, `PDFLayoutEditor::render()` and
`VerificationPage::render()` with the objects they localize (`fixture.admin`, the edit locks' objects included).

- Drive the scripts through their own controls and check what they send (a stubbed `fetch()`), not through test hooks.
- Work an admin script defers to animation frames (jsdom paces them at display rate) is awaited with `until()`, not a
  fixed number of `settle()` rounds, which sometimes end too early.

#### jsdom quirks

- Browser APIs jsdom doesn't have (canvas drawing, layout) are out of reach here and belong to the [E2E suite](#e2e-suite).
- front.js boots on `DOMContentLoaded`, which jsdom fires *after* `loadPage()` returns. Until then `loadPage()` makes the
  document read as still loading, as it does for a page's footer scripts. A test that needs the booted
  page (whole forms from `fixture.forms`) awaits it first; see `open()` in `form-flow.test.js`.

### E2E suite

Specs in `tests/e2e/specs/`, run with Playwright in Chromium, Firefox and WebKit, Safari's engine. Dev-only; nothing ships.

**What it runs against** (`tests/e2e/site/`)

- The real WordPress in `vendor/roots/wordpress-no-content`, served by `php -S` through `router.php`. The site's
  `wp-content` is a folder of the run's own in the temp dir: a minimal theme, a test mu-plugin, and the plugin as a
  link (a junction on Windows) to the repository, or to the plugin unpacked from the release zip
  (`FABRICATOR_E2E_PLUGIN`, which the build sets).
- The integration suite's database, with tables of its own (prefix `e2e_`). `install.php` installs the site from
  scratch on every run, before the server starts, dropping only its own tables; `php tools/e2e.php` (`npm run test:e2e`) starts the portable test
  database when no server is named, as the build does.
- The test mu-plugin writes every mail to an outbox folder instead of sending it, answers reCAPTCHA's `siteverify`
  ("e2e-pass" passes), and adds an admin notice on every screen for the notice dock checks.
- Browsers: the installed Google Chrome as Chromium where there is one, Playwright's own Firefox and WebKit
  (`tests/e2e/support/browsers.js`; `--install` downloads what is missing, which the build and its setup do).

**Writing specs**

- **Data through the CLI helper.** `support/site.js` `wp()` runs one `site/wp.php` command (a form, a page, an
  option), loading WordPress as WP-CLI would. A form gets each field type's defaults, as one added from the palette.
  The site has no test-only HTTP endpoint.
- **One site, one worker.** Every spec shares the site, and on Windows `php -S` answers one request at a time.
  Browsers run in parallel only as separate sites: the release build starts one run per browser (`--project=…`), each
  with its own `FABRICATOR_E2E_PORT`, `FABRICATOR_E2E_TABLE_PREFIX`, `FABRICATOR_E2E_STATE` (logins, results) and
  `FABRICATOR_E2E_CONTENT`. A spec
  creates its own forms and pages under `uniqueName()`, and resets what it changes globally (an option, a lock).
- **Logins** come from `auth.setup.js` (`auth.admin`, `auth.admin2`). Mail is read with `mailWithSubject()`.
- **Heartbeats are asked for**, `wp.heartbeat.connectNow()`, not waited for.
- **Drag like a hand.** Move in steps and rest at the drop point before letting go (`dragRow()` in
  `builder.spec.js`): the builder places its drop line on the animation frame after a dragover, and Playwright's
  WebKit reports drag positions that trail the pointer until it rests.
- **Close a tab with `page.close()`**, not `{ runBeforeUnload: true }`: Playwright's WebKit then leaves the page open
  and no pagehide fires. Close pages one by one before their context: closing a context sends no beacon.
- **A page that is navigating can't be looked at.** To check what a form submission shows before the next page, stop
  the real submission with a submit listener added after the page's own (see the verifier overlay spec).
- WebKit runs no event listener in a sandboxed document that may not run scripts (the rich-text editors' iframes);
  code that must notice edits there uses a MutationObserver.

### Manual checks

`TESTING.md` holds only what needs a person.

- If TESTING.md lists a bug fix as a manual regression check and the bug can be reproduced without a browser, write a
  test that reproduces it instead.
- When a test takes over an item, remove the item from TESTING.md and add the test to its "What is automated" table.
  Keep any manual remainder (the part no test reaches) rather than dropping the whole item.
- Section numbers in TESTING.md stay fixed: tests cite them.

---

## Security review

When reviewing or significantly modifying a file, check it against these frameworks:

| Framework | Focus |
|---|---|
| **Best Practices** | Clean code, modularity, error handling, performance |
| **OWASP Top 10** | Injection, broken access control, SSRF, XSS, CSRF, insecure deserialization, etc. |
| **CERT Coding Standards** | Insecure constructs, undefined behaviour, input validation |
| **NIST SSDF** | Protecting software, producing secure software, responding to vulnerabilities |
| **OWASP ASVS** (Level 1–2) | Testable checklist version of Top 10: auth/session, cryptography, business logic (rate limiting, replay), file/resource handling, config hygiene. Level 3 (nation-state threat model) is out of scope for this plugin. |
| **WordPress Security Sniffs** | Nonce verification, output escaping, input sanitization, `$wpdb` preparation, capability checks: the `WordPress.Security.*`/`WordPress.DB.PreparedSQL*` sniff categories specifically, not general WPCS style rules (those belong to the day-to-day `.phpcs.xml` PSR-1/2 gate). |
| **GDPR / Data-Protection-by-Design** | Data minimization, storage limitation, right-to-erasure, consent validity (freely-given vs. forced, timestamped/demonstrable per Art. 7(1)), third-party data flows (e.g. reCAPTCHA, IBAN lookups) and their disclosure. A compliance review, not a code-pattern check. |
| **CWE Top 25** | Language-agnostic cross-check against OWASP/CERT: path traversal, command/code injection, integer overflow, uncontrolled resource consumption, unrestricted upload, null deref, unsafe deserialization, hardcoded credentials, via `pheromone/phpcs-security-audit`'s `BadFunctions`/`Misc` sniffs (its Drupal-specific sniffs are excluded). |

OWASP ASVS and GDPR are checklist/compliance frameworks with no linter. Evaluate them by hand.

### Linters

**`.phpcs.xml`: style.** The day-to-day PSR-1/PSR-2 gate. Run `vendor/bin/phpcs`. **New code adds no warnings.**

**`.phpcs-review.xml`: WordPress.org's review.** Escaping, nonce verification and input sanitizing over the shipped
code, with `phpcs:ignore` switched off and no custom sanitizer: what the reviewers' scanner reports, which Plugin Check
and the security ruleset don't (both honour the ignores). A release gate with zero findings, apart from the named
`reviewExceptions` in `tools/build-config.php`; an exception that matches nothing any more fails it too. See
[Request input and output](#request-input-and-output).

The reviewers' own scanner asks more than WPCS's sniffs do, so the ruleset adds three of the plugin's own
(`tools/phpcs/FormFabricatorReview`, dev-only):

- **`LateEscape`.** Everything an `echo`, `print`, `<?=`, `printf()` or `wp_die()` prints is a literal or a direct
  `esc_*()`/`wp_kses*()` call written at the print. A helper's return value, a variable escaped earlier, an `absint()`
  or `(int)`, an interpolated string or an attribute fragment (`'<div' . $attrs . '>'`) fails. Where the literal before
  a value shows its HTML context, the function must fit it: `esc_html()` in text, `esc_attr()` in an attribute,
  `esc_url()` for a URL attribute's value, `esc_textarea()` in a textarea, `esc_js()` in an event handler. Inline CSS and
  JS for `wp_add_inline_style()`/`wp_add_inline_script()` follow the same rule with `wp_strip_all_tags()`,
  `sanitize_hex_color()`, `absint()`, `wp_json_encode()` and `esc_js()`. Markup built in a string (an assignment, a
  return or an array value whose literals open a tag or set an attribute) follows it too: see
  [Request input and output](#request-input-and-output).
- **`RequestInput`.** A superglobal is read only as `sanitize_*(wp_unslash($_POST['k']))` (no `??` inside, nothing
  between), its keys as `array_map('sanitize_…', array_keys(…))`, and `$_FILES` parts directly in their sanitizer;
  beside that only in `isset()`/`empty()` and a type guard.
- **`NonceShape`.** A nonce check no path can skip: `check_ajax_referer()` on its own, or an `if` at the top of the
  handler that holds only the check (and `isset()`) and ends the request. A check stored in a variable, joined with
  `&&`, or inside a branch fails; a loop may check a nonce per item once the handler's own check passed. Every
  `wp_ajax_`/`admin_post_` handler registered with a callback in the same file checks one.

`tests/Unit/Tools/ReviewSniffsTest.php` runs the three on the shapes they report and the ones they pass. A finding a
sniff gets wrong is fixed in the sniff, with a case there; one the code can't avoid is a named `reviewExceptions` entry.

**`.phpcs-security.xml`: security.** Covers the WordPress-Security and CWE-Top-25 rows of the table above, using
`wp-coding-standards/wpcs`'s security sniffs (including `WordPress.PHP.IniSet`) and `pheromone/phpcs-security-audit`,
both dev dependencies. Run `vendor/bin/phpcs --standard=.phpcs-security.xml`.

- **Errors are a release gate.** The build runs it with `-n` (errors only), because WordPress.org's Plugin Check
  rejects the same errors.
- **Warnings are review material, not a gate.** The security-audit sniffs flag *any* filesystem or callback call with a
  non-literal argument. That is a heuristic, not proof of a real issue. For a confirmed false positive, add a targeted
  `phpcs:ignore` comment with a justification rather than restructuring sound code.
- **The ruleset reports no warnings.** Every warning so far was reviewed and carries its `phpcs:ignore` and reason, so
  a new warning means new code to look at. The dev-only scripts (`tools/`, `languages/*.php`) switch off the
  warning-only sniffs their job trips (file and process access) with a `phpcs:disable` at their top; the error-level
  checks still cover them. phpcs can't exclude the security-audit sniffs by folder, only everywhere.
- **A `phpcs:ignore` covers only the next line.** No ignore is needed for escaping, nonces or sanitizing:
  `.phpcs-review.xml` passes without any, and an ignore there would only hide a finding from Plugin Check.

### Plugin Check

WordPress.org reviews a submitted plugin with its Plugin Check plugin. The release build runs the same checks, static
and runtime, on the plugin unpacked from its zip (`tools/plugincheck.php`), and **any error or warning fails it**:
errors stop a submission, and warnings are what the review asks about.

- It runs `wp plugin check` with WP-CLI in a site of its own, the E2E suite's (`tests/e2e/site/install.php`, tables
  `pc_`), with Plugin Check linked in beside the plugin. The site lies in the temp dir, never in the repository:
  Plugin Check skips every file under a folder named `.git`, matching the whole path, and would pass an empty plugin;
  the script refuses such a path. `wp plugin check` exits 0 whatever it finds, so the script
  reads its findings and lists each with file, line and code (`fabpcReport()`).
- Plugin Check and WP-CLI are downloaded once by the build (or its setup), checked against the SHA-256 pinned in
  `tools/plugincheck-lib.php`, and kept beside the test database (`%LOCALAPPDATA%\FormFabricator\plugin-check`, or
  `~/.cache/formfabricator/plugin-check`). An offline build without them skips the gate with a warning. To update
  either, change its version and SHA-256 together.
- `php tools/plugincheck.php [plugin folder]` runs it on its own, on the last build's `build/formfabricator` by
  default, with the test database the build uses.
- A code-sniffer finding the plugin cannot avoid gets a `phpcs:ignore` with its reason, as for the security linter;
  Plugin Check's PHPCS-based checks honour it. Its other checks (headers, readme, file types) have no ignore.

---

## Translations

**What is in the repo, and what ships**

| File | In repo | Ships |
|---|---|---|
| `languages/formfabricator.pot` (source strings) | Yes | Yes |
| `languages/formfabricator-de_DE.po` / `.mo` (German) | Yes, for submission via translate.wordpress.org | No |
| `languages/make-pot.php`, `languages/compile-mo.php` (tools) | Yes | No |

The `.po`/`.mo` don't ship because WordPress loads them itself: since WP 4.6, core auto-loads a plugin's translation
from `wp-content/languages/plugins/` the first time its text domain is used, once the plugin is approved and a
translation is published there. Nothing in the plugin's own code loads a bundled `.mo` at runtime.

The release build strips the `.po`/`.mo` and both tools from the package, and its verification step fails the build if a
tool slips in.

**Updating the `.pot`.** The `.pot` is generated, never hand-edited. `languages/make-pot.php` stands in for
`wp i18n make-pot`. Run it after adding or changing any translatable string:

```
php languages/make-pot.php            # rewrite languages/formfabricator.pot
php languages/make-pot.php --check    # exit 1 if it is out of date (pre-release gate)
```

It is idempotent: when nothing changed, a re-run rewrites nothing, not even the timestamp.

**Knowing when a translation needs work.** A successful release build says at its end, for each `.po`, whether it is up
to date or which strings are new, untranslated, fuzzy or no longer used, and whether its `.mo` was compiled from it
(`tools/translations-lib.php`; on its own: `php tools/translations.php`). It never fails the build: the translations don't
ship, and a string without one shows in English. A changed English string counts as a new one and an unused one. What
is imported on translate.wordpress.org it can't see.

**Updating the `.mo`.** After editing a `.po` by hand, recompile it with the bundled compiler (no `msgfmt` or WP-CLI
needed):

```
php languages/compile-mo.php languages/formfabricator-de_DE.po
```
