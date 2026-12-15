.. _feature-65:

=======================================================================
Feature: #65 - Findings belong to the content element they are shown in
=======================================================================

Description
===========

The scan assigned a finding of the rendered page to a content element only
when it could match the finding to stored content: a heading text, an image
file, a link or a table. Every other finding, for example an empty heading in
the text of a content element, belonged to no content element. It was treated
as a developer finding and was missing at the element and in the list
**Findings for editors** of the **Page** module.

While the frontend renders the page for the scan, it now wraps every content
element in HTML comments. A finding that no stored content matches belongs to
the innermost content element of the page it is rendered in, if the stored
texts of that element contain the element of the finding: the same tag with the
same text and the same attributes. Markup the template adds inside a content
element, such as an icon or a heading of an empty header field, belongs to no
content element. The rule of the finding still decides who fixes it.

The markers are only rendered for the scan of a logged in backend user, never
for visitors, and the page is not cached in that request. See
:ref:`developer-corner-classification`.

Impact
======

The address the scan loads carries the new query parameter
:php:`tx_a11ybydefault_scan`. It is added to
:php:`$GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters']`.

The extension adds :typoscript:`tt_content.stdWrap.a11yByDefaultContentElementMarkers = 1`
to the global TypoScript. Content rendered without the :typoscript:`tt_content`
TypoScript object gets no markers.

The content facts handed to the browser have the new property :js:`markup`
per content element: the stored values of the text fields its type shows,
without the internal note. The index the matchers use has the new properties
:js:`contentElementUids` and :js:`storedMarkup`.

.. index:: Frontend, TypoScript, JavaScript, ext:a11y_by_default
