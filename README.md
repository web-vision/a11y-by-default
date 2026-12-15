# TYPO3 Extension `a11y_by_default` (A11y by default - Accessibility Checker)

Accessibility checker backend module for TYPO3 using axe-core and HTML CodeSniffer.


|                  | URL                                                         |
|------------------|-------------------------------------------------------------|
| **Repository:**  | https://github.com/web-vision/a11y-by-default               |
| **Read online:** | https://docs.typo3.org/p/fgtclb/a11y-by-default/main/en-us/ |
| **TER:**         | https://extensions.typo3.org/extension/a11y_by_default/     |

## Compatibility

| Branch | Version | TYPO3     | PHP                                          |
|--------|---------|-----------|----------------------------------------------|
| main   | 2.x-dev | v13 + v14 | 8.2, 8.3, 8.4, 8.5                           |

## What it does

The goal of this extension is to provide a backend module that shows current accessibility problems of the page selected in the page tree. It helps editors and developers identify and fix accessibility issues directly within the TYPO3 backend.

### Key Features:
- **Client-side Scanning:** Scans run directly in the user's browser using the **TYPO3 View Module technique**. This ensures the rendered page respects the logged-in backend user's session and access rights.
- **Multiple Engines:** Supports **axe-core** (default) and **HTML CodeSniffer** (user-selectable).
- **Issue Classification:** Distinguishes between issues that can be fixed by editors (e.g., content-related) and those that require developer intervention (e.g., template-related).
- **No Data Persistence:** Reports are generated fresh on each call and are not saved to the database.
- **Page Layout Integration:** Shows a hint above the Page Layout module if problems are found on the current page.

## Installation

### Via Composer

```bash
composer require fgtclb/a11y-by-default
```

### Manual Installation

1. Download the extension.
2. Upload it to `typo3conf/ext/a11y_by_default`.
3. Activate the extension in the Extension Manager.

## Usage

1. Open the **Accessibility** module in the web section of the TYPO3 backend.
2. Select a page in the page tree.
3. The extension will automatically render the page and perform an accessibility scan.
4. Review the found notices, warnings, and errors.
5. Use the provided links to learn how to fix the identified issues.

## Development

### JavaScript/TypeScript Build

The JavaScript is built from TypeScript. To build the assets, use the provided `runTests.sh` script:

```bash
./Build/Scripts/runTests.sh -s npmInstall
./Build/Scripts/runTests.sh -s buildJs
```

### Testing

The extension includes functional and unit tests for both PHP and JavaScript.

```bash
# Run PHP unit tests
./Build/Scripts/runTests.sh -s unit

# Run PHP functional tests
./Build/Scripts/runTests.sh -s functional

# Run JavaScript linting
./Build/Scripts/runTests.sh -s lintJs
```

#### Acceptance tests

The backend acceptance suite (Codeception with `typo3/testing-framework`) drives a headless Chrome through a TYPO3
backend built from fixtures. Everything runs in containers (Apache, php-fpm, Chrome and the database), nothing is
needed on the host except docker or podman. Install the dependencies for the TYPO3 version first:

```bash
./Build/Scripts/runTests.sh -t 13 -s composerUpdate
./Build/Scripts/runTests.sh -t 13 -s acceptance
```

The usual options apply: `-t 13|14` for the TYPO3 version, `-p` for the PHP version and
`-d sqlite|mariadb|mysql|postgres` for the database (default `sqlite`). Arguments after `--` go to `codecept run`, for example
`./Build/Scripts/runTests.sh -s acceptance -- Backend/LoginCest.php:adminLogsIn`. Screenshots and HTML dumps of a
failed test are written to `.Build/acceptance-output/`.

The suite lives in `Tests/Acceptance/`:

* `Fixtures/` holds the database fixture (page tree, content elements, an admin and an editor group with and one
  without access to the module `web_a11y_by_default`, plus a user in each), the site configuration and the example
  image.
* `Backend/` holds the tests. `$I->useExistingSession('admin' | 'editorWithModule' | 'editorWithoutModule')` logs a
  fixture user in.
* `Support/Helper/Axe.php` provides `$I->runAxe('<css selector>')`: it runs the bundled axe-core inside the page under
  test and fails on every violation. A rule can be allowed per call, with a reason, so the allow-list shows what is
  still open.

Without the PHP extension GD the extension must still load. This is checked with a PHP that has GD unloaded:

```bash
./Build/Scripts/runTests.sh -s functionalNoGd
```

## Create a release (maintainers only)

Prerequisites:

* git binary
* ssh key allowed to push new branches to the repository
* GitHub command line tool `gh` installed and configured with user having permission to create pull requests.

**Prepare release locally**

> Set `RELEASE_BRANCH` to branch release should happen, for example: 'main'.
> Set `RELEASE_VERSION` to release version working on, for example: '1.0.0'.

```bash
echo '>> Create release based on configuration' ; \
  RELEASE_BRANCH='main' ; \
  RELEASE_VERSION='1.1.1' ; \
  DEV_VERSION='2.0.0' ; \
  echo ">> Checkout branches" && \
  git checkout main && \
  git fetch --all && \
  git pull --rebase && \
  git checkout ${RELEASE_BRANCH} && \
  git pull --rebase && \
  echo ">> Create release ${RELEASE_VERSION}" && \
  git checkout -b release-${RELEASE_VERSION} && \
  sed -i "s/^COMPOSER_ROOT_VERSION.*/COMPOSER_ROOT_VERSION=\"${RELEASE_VERSION}\"/" Build/Scripts/runTests.sh && \
  sed -i "s/^  RELEASE_VERSION.*/  RELEASE_VERSION='${RELEASE_VERSION}' ; \\\\/" README.md && \
  sed -i "s/^  DEV_VERSION.*/  DEV_VERSION='${DEV_VERSION}' ; \\\\/" README.md && \
  tailor set-version ${RELEASE_VERSION} && \
  composer config "extra"."typo3/cms"."version" "${RELEASE_VERSION}" && \
  echo "${RELEASE_VERSION}" > VERSION && \
  git add . && \
  git commit -m "[RELEASE] ${RELEASE_VERSION}" && \
  git push --set-upstream origin release-${RELEASE_VERSION} && \
  gh pr create --fill --base ${RELEASE_BRANCH} --title "[RELEASE] ${RELEASE_VERSION}" && \
  sleep 10 && \
  gh pr checks --watch --interval 2 && \
  sleep 10 && \
  gh pr merge -rd --admin && \
  git remote prune origin && \
  git tag ${RELEASE_VERSION} && \
  git push origin ${RELEASE_VERSION} && \
  echo ">> Post-release - set dev version: ${DEV_VERSION}-dev" && \
  git checkout -b set-dev-version-${DEV_VERSION} && \
  sed -i "s/^COMPOSER_ROOT_VERSION.*/COMPOSER_ROOT_VERSION=\"${DEV_VERSION}-dev\"/" Build/Scripts/runTests.sh && \
  tailor set-version ${DEV_VERSION} && \
  composer config "extra"."typo3/cms"."version" "${DEV_VERSION}-dev" && \
  echo "${DEV_VERSION}-dev" > VERSION && \
  git add . && \
  git commit -m "[TASK] Set dev version ${DEV_VERSION}" && \
  git push --set-upstream origin set-dev-version-${DEV_VERSION} && \
  gh pr create --fill --base ${RELEASE_BRANCH} --title "[TASK] Set dev version \"${DEV_VERSION}-dev\"" && \
  sleep 10 && \
  gh pr checks --watch --interval 2 && \
  sleep 10 && \
  gh pr merge -rd --admin && \
  git remote prune origin
```


## Sponsoring

These features of version 2.0.0 were made possible by sponsors.

### AI and image checks

<a href="https://a11y-by-default.de/"><img
  src="Documentation/Images/Sponsors/a11y-by-default.jpg" alt="a11y by default" height="60"></a>
&nbsp;&nbsp;
<a href="https://www.fgtclb.com/"><img
  src="Documentation/Images/Sponsors/fgtclb.svg" alt="FGTCLB" height="60"></a>
&nbsp;&nbsp;
<a href="https://www.fes.de/"><img
  src="Documentation/Images/Sponsors/fes.svg" alt="Friedrich-Ebert-Stiftung" height="60"></a>

Alternative text suggestions generated by an AI provider (Anthropic, OpenAI or a local Ollama), checks of the image
data (missing, too short or meaningless alternative texts, file names as alternative text, titles repeating the
alternative text), decorative images, the contrast of text in images, a file name convention for uploads and the
findings in the edit forms of content elements and images.

### Workspace support

<a href="https://a11y-by-default.de/"><img
  src="Documentation/Images/Sponsors/a11y-by-default.jpg" alt="a11y by default" height="60"></a>
&nbsp;&nbsp;
<a href="https://www.fgtclb.com/"><img
  src="Documentation/Images/Sponsors/fgtclb.svg" alt="FGTCLB" height="60"></a>
&nbsp;&nbsp;
<a href="https://www.fes.de/"><img
  src="Documentation/Images/Sponsors/fes.svg" alt="Friedrich-Ebert-Stiftung" height="60"></a>

The Accessibility module, the summary in the Page module and the findings in the edit forms can be switched on for every
workspace and then check the workspace version of a page.

## Credits

Inspired by the pa11y dashboard layout.
Developed by Markus Hofmann (web-vision GmbH).

## Supported Versions

| Version | Supported          | End of Support            |
|---------|--------------------|---------------------------|
| 2.x     | :white_check_mark: | 2029-06-30                |
| 1.x     | :x:                | with the release of 2.0.0 |

## Security

Found a vulnerability? Please report it privately via our
[security report form](https://security.web-vision.de) — **do not** open a public issue.
See [SECURITY.md](SECURITY.md) for the full vulnerability disclosure policy,
including what to expect and our safe harbor statement.

## Simplified EU Declaration of Conformity (Annex VI)

> Hereby, web-vision GmbH declares that the product with digital elements
> type A11y by default - Accessibility Checker is in compliance with Regulation (EU) 2024/2847.
>
> The full text of the EU declaration of conformity is available at the
> following internet address:
> https://security.web-vision.de/conformity/web-vision/a11y-by-default/1.1.0/en/

The full declarations are also included in this repository:
[English](EU-Declaration-of-Conformity.md) ·
[Deutsch](EU-Konformitaetserklaerung.md).

## License

This extension is released under the [GPL-2.0-or-later](LICENSE) license.
