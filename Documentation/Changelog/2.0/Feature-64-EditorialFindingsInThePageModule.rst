.. _feature-64:

=========================================================
Feature: #64 - Editorial findings in the page module list
=========================================================

Description
===========

The list behind **Show findings** in the summaries of the **Page** module
showed only the findings of the image data. Findings of the rendered page that
the editor has to fix, for example a heading level that is skipped in a
content element, were counted in the summary but not listed.

The list is now titled **Findings for editors** and shows all of them:

*   The findings of the image data, as before.
*   Every finding of the scan of the rendered page that the classification
    gives the editor. It is listed in the group of its content element, with
    the edit button of that element, or in the group **Page** when it belongs
    to no content element. Each names its severity, the rule and what the
    editor should do.
*   Findings for developers are not listed; they stay in the **Accessibility**
    module.

The notice below a content element counts the findings of the scan at that
element as well. The status announcement and the message of **Check again**
say "Findings for editors: N" and count the same findings as the list. Both
the **Columns** view and every column of the language comparison view have
their list.

See :ref:`users-manual-image-findings-page-module`.

Impact
======

The browser event :js:`a11y-by-default:scan-finished` carries the new
property :js:`editorFindings`: the findings of the scan the classification
gives the editor, each as an object with the properties :js:`issue` and
:js:`classification`. Listeners that do not know it are not affected.

The labels :xml:`list.heading`, :xml:`list.status`, :xml:`list.empty`,
:xml:`list.scanFailed` and :xml:`recheck.done` of
:file:`locallang_imagecheck.xlf` have new texts.

.. index:: Backend, JavaScript, ext:a11y_by_default
