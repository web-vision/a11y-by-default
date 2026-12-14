.. _feature-57:

=============================================================
Feature: #57 - Language selection in the Accessibility module
=============================================================

Description
===========

The module **Accessibility** has a language selection in its document header,
shown the way the core modules show theirs.

*   The selection offers the default language and the languages the page is
    translated to that are enabled in the site and that the backend user may
    access. A page without translations has no selection. Hidden and
    scheduled translations are offered too, translations that exist only in a
    workspace only in that workspace, on TYPO3 13.4 as on 14.3.
*   The rendered page is scanned in the selected language, the image data
    findings in the list are limited to it (content in "all languages" is
    always included), and the button **Run Accessibility Scan** scans it again.
*   The text "Scanned language" above the results names the language.
*   The scan compares the rendered page with the content elements of the
    selected language only, as the summary above the page module does: the
    elements of that language and of "all languages", and for a language with
    ``fallbackType: fallback`` the default elements without a visible
    translation. The texts of other languages no longer reach the browser,
    and a text stored in another language no longer decides whether a finding
    goes to the editor or the developer.
*   A language with ``fallbackType: fallback`` shows the content elements
    of the default language that have no visible translation in it (none, or
    only a hidden or scheduled one). The findings of their images are listed
    and counted for the scanned language, marked "Comes from the default
    language record, no visible translation exists. Fix it there.", and their
    edit button opens the default language record. Content elements shown from
    their translation keep their findings in the default language. The image
    data checks cover these images, so the image text rules they replace drop
    nothing. With ``strict`` and ``free`` the page shows no content of
    the default language, nothing changes there.
*   Findings in other languages that the user may access are counted on the
    server and shown above the results, for example "2 more findings in other
    languages". They are no finding of the list.
*   A language that is not offered, stored or requested, is replaced by the
    default language on every request.
*   The link of the summary above the page module opens the module in the
    language the summary scanned.

TYPO3 13.4 stores the selection in the module data of the module (the request
parameter :php:`language`), TYPO3 14.3 in the page context and the shared page
preferences of the user (the request parameter :php:`languages`). The
interface :php:`FGTCLB\A11yByDefault\Backend\ModuleLanguageSelectorInterface`
hides the difference, with one implementation per core version. Its method
:php:`moduleUri()` builds the URL of the module for a page and a language.

Impact
======

The interface :php:`FGTCLB\A11yByDefault\Backend\BackendViewLanguagesInterface`
returns the languages the current backend view shows, be it the page module or
the module **Accessibility**. The image data provider uses it to put the
parameter :php:`languages` into the URL of its route. The interface
:php:`FGTCLB\A11yByDefault\Backend\PageModuleLanguagesInterface` keeps
answering for the page module only.

.. index:: Backend, ext:a11y_by_default
