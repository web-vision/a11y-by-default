.. _breaking-69:

===========================================================
Breaking: #69 - Every rule of the scan has an assignee now
===========================================================

Description
===========

Only a few rules of axe-core were assigned to the editor or the developer.
The findings of all other rules were reported as an issue that "requires
investigation by a developer".

Every rule that axe-core runs by default now has a responsibility. A rule
goes to the editor where an editor can cause the problem in a content element
with the standard permissions, and to the developer where only the template,
the CSS or the site configuration can cause it. The rich text editor of TYPO3
removes roles, ARIA attributes, ``tabindex`` and inline styles when the text
is saved, and masks form elements, frames, media and embedded objects, so
those findings stay with the developer.

New for the editor, each with a hint that also names the case of the
template:

*   a heading without text (``empty-heading``), before a developer task;
*   a video without a title (``frame-title``), before a developer task;
*   an alternative text that repeats the caption (``image-redundant-alt``);
*   broken lists and definition lists (``list``, ``listitem``,
    ``definition-list``);
*   tables with an empty header cell (``empty-table-header``) or a summary
    that repeats the caption (``table-duplicate-name``);
*   an invalid language mark in the text (``valid-lang``);
*   sound that plays automatically (``no-autoplay-audio``).

A table cell that refers to a missing header (``td-headers-attr``) goes to
the developer now, because the table template sets the ``headers``
attribute.

As before, a finding of an editor rule goes to the developer when it cannot
be assigned to a content element.

Impact
======

Editors see more findings in the **Accessibility** module and in the summary
above the **Page** module, developers no unclassified findings of axe-core.

The rules of the extension cannot be overridden with
:php:`ModifyScanSettingsEvent`. A classification a listener registers for
one of the axe-core rules that had none so far is no longer used.

Affected installations
======================

Installations with a listener of :php:`ModifyScanSettingsEvent` that calls
:php:`addClassificationRule()` with the id of an axe-core rule.

Migration
=========

Check the classification of the extension for these rules in
:ref:`users-manual-classification`. Remove the call from the listener, as
it has no effect any more. Rules of your own issue providers are not
affected.

.. index:: Backend, JavaScript, ext:a11y_by_default
