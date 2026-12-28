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

## Setup

Install the extension:

```
composer require straschek-io/typo3-form-status-codes
```

Then switch it on in the TypoScript setup of your sitepackage. The second line
is the only one every site needs; without it nothing changes.

`EXT:my_sitepackage/Configuration/TypoScript/setup.typoscript`

```
@import 'EXT:form/Configuration/TypoScript/setup.typoscript'
@import 'EXT:form_status_codes/Configuration/TypoScript/setup.typoscript'
```

If EXT:form is already included as static template or site set, leave out the
first line.

The form needs the finisher that EXT:form ships as `Confirmation`. The name is
fixed by TYPO3; this extension only replaces the class behind it, so a form that
already has the finisher needs no change. In the form editor it is called
"Confirmation message", in the file it looks like this:

`fileadmin/form_definitions/contact.form.yaml`

```yaml
finishers:
  -
    identifier: Confirmation
    options:
      message: 'Thank you for your message.'
  # the other finishers, such as the mail, stay as they are
```

### Only with your own confirmation template

After sending, the browser jumps to the form identifier. The template of
EXT:form has it as `id`, your own one needs it too:

`EXT:my_sitepackage/Resources/Private/Form/Finishers/Confirmation/Confirmation.html`

```html
<div id="{form.identifier}">
    {message -> f:format.nl2br()}
</div>
```

### Only with your own form configuration

This extension registers its YAML file under the key `150`. Give yours a higher
one if it changes other settings of the form, and do not set
`rendererClassName` of `Form` or `implementationClassName` of `Confirmation`
in it, they belong to this extension:

`EXT:my_sitepackage/Configuration/TypoScript/setup.typoscript`

```
plugin.tx_form.settings.yamlConfigurations.200 = EXT:my_sitepackage/Configuration/Form/MyForm.yaml
```

### Only with Hotwired Turbo

Remove `data-turbo="false"` from the form if you had set it: Turbo handles 303
and 422 itself. It does not jump to the form after the redirect, though, the
page stays at the top. If that matters, scroll there in your own script.

## How it works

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
