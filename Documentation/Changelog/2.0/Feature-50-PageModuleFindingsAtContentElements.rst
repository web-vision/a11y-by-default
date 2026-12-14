.. _feature-50:

==================================================================
Feature: #50 - Findings at the content elements in the page module
==================================================================

Description
===========

The summary above the **Page** module has two additions.

*   The button **Check again** fetches the image data of the page again and
    refreshes the list, the counts and the colour of the summary. The scan of
    the rendered page is not repeated, it runs when the page module is loaded.
    The button reads only what the checks know already: it starts neither an AI
    request nor a text contrast analysis. While it works it is marked as busy
    and keeps the focus, and the result is announced in a status region.
*   A content element with image findings shows a collapsed notice below its
    preview: the number of findings and a badge per severity. It opens to the
    list of the findings of the element, with the edit buttons of the summary.
    Findings without a content element are only listed in the summary.

The notices are added by the JavaScript of the summary to the frame the page
module draws around every content element. The frame does not depend on the
preview renderer of the element, so it works for the core elements and for
elements of other extensions alike, in TYPO3 13.4 and 14.3. A PHP event of the
core could not do this: the preview events only change the content of a
preview, and the findings are only known after the scan in the browser.

Impact
======

Editors with access to the accessibility module see the button and the
notices, others see none of it. The button asks the browser event
:js:`a11y-by-default:recheck-provider` with the detail :js:`pageUid` and
:js:`identifier` of an issue provider. The summary fetches that provider again
and answers with :js:`a11y-by-default:scan-finished`, or with
:js:`a11y-by-default:scan-failed` when there is no scan to refresh. Lists of
other extensions that listen to these events are updated as after the scan.

.. index:: Backend, JavaScript, ext:a11y_by_default
