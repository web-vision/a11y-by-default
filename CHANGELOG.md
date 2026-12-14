# Changelog

## 2.0.0

The vendor changes from `WebVision` to `FGTCLB`. The extension key `a11y_by_default` stays.

### Breaking changes

This is a clean break, no class aliases are provided. See the upgrade section of the documentation for the steps.

- PHP namespace `WebVision\A11yByDefault\` is now `FGTCLB\A11yByDefault\`, including `Core13`, `Core14` and the
  test namespace. Listeners for `ModifyScanSettingsEvent` and `ModifyInjectVariablesViewHelperEvent` have to import
  the new namespace.
- The Composer package `web-vision/a11y-by-default` is now `fgtclb/a11y-by-default`. The old package is abandoned
  and receives no further releases or security fixes; version 1.x is not supported any longer. The new package
  declares a Composer conflict with the old one, so extensions requiring `web-vision/a11y-by-default` have to
  require `fgtclb/a11y-by-default:^2` instead.
- The JavaScript import prefix `@web-vision/a11y-by-default/` is now `@fgtclb/a11y-by-default/`.
- The Fluid ViewHelper namespace `http://typo3.org/ns/WebVision/A11yByDefault/ViewHelpers` is now
  `http://typo3.org/ns/FGTCLB/A11yByDefault/ViewHelpers`. Overridden summary templates have to use it.
- The page TSconfig key for template overrides `templates.web-vision/a11y-by-default` is now
  `templates.fgtclb/a11y-by-default`.

## 1.1.0

This release checks the quality of image alternative texts, shows scan findings in the backend user's language, and
opens the scan to other extensions: they can add their own findings to the report and their own lists to the page
module summary.

The features of this release were sponsored by [a11y by default](https://a11y-by-default.de/),
[FGTCLB](https://www.fgtclb.com/) and the [Friedrich-Ebert-Stiftung](https://www.fes.de/).

### Features

#### Image text checks

Four new rules check what axe-core and HTML CodeSniffer do not (#27):

| Rule | Finds |
| :--- | :--- |
| `a11y-img-alt-filename` | An alternative text that is a file or camera name, such as `IMG_1234` |
| `a11y-img-alt-too-short` | An alternative text of only a few characters |
| `a11y-img-alt-redundant-prefix` | An alternative text that starts with "Photo of" or similar |
| `a11y-redundant-img-title` | An image title that repeats the alternative text, so screen readers read it twice |

The rules run on the rendered preview after either engine, in the module and in the page module summary. Empty
alternative texts stay untouched, as they mark decorative images. Whether a finding goes to the editor or to a
developer depends on whether the stored file reference or the template causes it.

#### Findings in the user's language

The title and description of a finding come from the scan engine and used to be English in every backend language.
axe-core now runs with the locale matching the backend user's language (18 languages). A regional variant such as
`fr_CA` falls back to its language (#25).

#### Extending the scan

Other extensions can now take part in the scan (#29):

- **Issue providers:** a listener to the new PSR-14 event `ModifyScanSettingsEvent` registers a URL whose findings
  are merged into the report. Provider data is validated, and a provider that fails or times out never breaks the
  scan: the report names it instead of claiming the page is free of problems.
- **Classification rules:** foreign rule ids can be classified as editor or developer findings. Built-in rules
  cannot be overridden.
- **Replacing the image checks:** a provider can replace one of the four image text rules above. The replacement only
  takes effect when the provider has delivered, so a failing provider never leaves the images unchecked.
- **Edit links to any record:** a finding can name the record that holds it, and its edit button opens that record.
- **Browser event:** `a11y-by-default:scan-finished` is dispatched after every successful scan.

#### Lists in the page module summary

Extensions can add their own lists to the summary above the page module instead of showing a second block (#30). The
summary is now a Fluid template with an injection place, `pageLayoutSummary`, filled through the new
`InjectVariablesViewHelper` and its event `ModifyInjectVariablesViewHelperEvent`. They are built like their
counterparts in `web-vision/deepl-base`, but are classes of their own. Injected lists sit in a collapsible details
area. They can report their numbers with the browser event `a11y-by-default:summary-counts`, so the counts in the
summary match what the lists show.

Without any listener, the module and the page module summary look and count as before.

The new extension points are described in the developer corner of the documentation, under "Extending the scan".

### Bugfixes

- Texts that never went through the label files are translated now: the edit button of a finding, the hint of
  unclassified findings, the severity badges above the page module, the title of the hidden preview frame and the
  error message of a failed scan. The help link of each finding names where it leads ("How to fix this issue")
  instead of the "Violations" section, and screen readers announce it together with the title of the finding (#26).
- The supported versions table in the security policy is corrected (#20).

### Translations

- The German translation is complete and revised. The developer corner field in user and group records was the
  last part still shown in English, and several module labels read like a literal translation (#24).
- New labels are added to all language files. Languages other than English and German are machine translations and
  may need a review by native speakers.

### Security and compliance

- A security policy with the supported versions and their end of support dates (#19, #22).
- The EU declaration of conformity under the Cyber Resilience Act, in English and German (#22).
- A CycloneDX SBOM is generated and uploaded to Dependency-Track for the default branch and every tag (#18).

### Development and CI

- CI containers run with docker, the MySQL functional jobs run on MySQL, and the database versions are pinned
  (#16, #17).

**Full Changelog**: https://github.com/web-vision/a11y-by-default/compare/1.0.1...1.1.0
