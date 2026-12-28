# form_status_codes

EXT:form answers every post with a page and status 200. Reloading that page
sends the form a second time, and scripts that go by the status code, such as
Hotwired Turbo, show neither the messages nor the confirmation. With this
extension the answers are:

| What happened | Answer |
|---|---|
| sent, all finishers done | 303 to the page of the form, which shows the confirmation once |
| next or previous step | 303 to the page of the form, which shows the step until the form is sent |
| input wrong or missing, honeypot filled, `__state` missing | 422 with the form |
| `__state` altered | 400 (EXT:form) |
| a finisher throws an exception | 500 |

Runs on TYPO3 13.4 with PHP 8.2 to 8.5.

## Installation

```
composer require straschek-io/typo3-form-status-codes
```

Nothing changes until a site switches it on in its TypoScript, after the setup
of EXT:form:

```
@import 'EXT:form_status_codes/Configuration/TypoScript/setup.typoscript'
```

Form definitions and templates stay as they are. The redirect carries the form
identifier as fragment. A custom template of the confirmation needs it as `id`,
otherwise the browser does not scroll there.

## How it works

Example: a contact form with the identifier `contact-12` on the page `/contact`.

A visitor leaves the mail address empty. The answer is the page with the form
and its messages, as before, only the status is different:

```
POST /contact?tx_form_formframework[action]=perform&…
→ 422, page with the form and its messages
```

The visitor fills in the address and sends the form again. The finishers run,
the mail goes out, and the browser is sent back to the page:

```
POST /contact?tx_form_formframework[action]=perform&…
→ 303, Location: https://example.org/contact#contact-12

GET /contact
→ 200, page with the confirmation in place of the form

GET /contact   (reload)
→ 200, page with the empty form, nothing is sent again
```

`FormRenderer` and `ConfirmationFinisher` note in `FormAnswer`, a request
attribute, what became of the form. `StatusCodeMiddleware` answers accordingly.

The confirmation or the next step is kept in the frontend session. As long as
something is kept for a page, this visitor gets the page uncached. The session
sets the cookie `fe_typo_user`; a static file cache in front of TYPO3 has to
let requests with this cookie through.

The confirmation finisher does not redirect itself, so finishers after it, such
as the mail, still run.

## Limits

- If TYPO3 catches errors in content elements
  (`config.contentObjectExceptionHandler`, the default in production), only a
  finisher that fails after the confirmation leads to a 500. A failure before
  it stays a 200 with the message of TYPO3.
- Without the finisher `Confirmation` a sent form still answers 200, unless
  another finisher redirects.
- If another plugin renders the form with `<formvh:render>`, the redirect leads
  to the action the form was sent to. Such a form needs its own target.

## Development

```
composer ci            # all checks
composer ci:php:unit   # unit tests only
composer fix:php:cs    # apply coding standards fixes
```

The unit tests cover the middleware. They do not render a real form.
