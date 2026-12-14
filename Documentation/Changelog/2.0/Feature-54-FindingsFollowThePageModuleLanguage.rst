.. _feature-54:

=======================================================
Feature: #54 - Findings follow the language of the page
=======================================================

Description
===========

The summary above the **Page** module now covers the language that the page
module shows, no longer all languages at once.

*   The image data findings in the list, the counts and badges in the summary,
    the notices at the content elements and the button **Check again** are
    limited to the language or languages shown. Content in "all languages" is
    always included.
*   The rendered page is scanned in the language shown. In the language
    comparison view, which shows several languages, one page is scanned: the
    one in the first language shown that the backend user may access, the
    default language when it is among them. Where the user may access none of
    the languages shown, the summary is not shown.
*   The content data that the scan matches its results against (headings,
    links, table texts and the alternative texts and titles of the images of
    the content elements) covers what the rendered page of the scanned language
    shows: the content in that language and in "all languages". Where the site
    language has :yaml:`fallbackType: fallback`, it also covers the content in
    the default language that has no translation into the scanned language. A
    hidden translation counts as missing, as the preview then shows the content
    in the default language.
*   Findings in other languages that the backend user may access are counted on
    the server and shown in the footer of the list, for example "2 more
    findings in other languages". Their alternative texts are not sent to the
    browser, and neither is the content data of languages other than the
    scanned one. Languages the user may not access are not counted.

TYPO3 13.4 keeps the selection in the module data of the page module, TYPO3
14.3 in the page context of the request. The interface
:php:`FGTCLB\A11yByDefault\Backend\PageModuleLanguagesInterface` hides the
difference, with one implementation per core version.

The module **Accessibility** has no language selection. It still scans the
default language and lists the image data findings of all languages, each
labelled with its language.

Impact
======

The route :php:`ajax_a11y_by_default_page_issues` accepts the parameter
:php:`languages` (a comma separated list of language uids). With it, the list
ends in one issue with the id :js:`image-check/other-languages`, no nodes, the
property :js:`note` set to :js:`true` and the number of findings in
:js:`count`. The summary takes issues with :js:`note` out of the scan result
before it counts, the browser event :js:`a11y-by-default:scan-finished` still
carries them for lists of other extensions.

.. index:: Backend, JavaScript, ext:a11y_by_default
