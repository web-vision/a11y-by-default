.. _important-60-missing-main-heading-for-editors:

=================================================================
Important: #60 - A missing main heading is reported to the editor
=================================================================

Description
===========

A page without an ``h1`` heading (axe rule ``page-has-heading-one``) had no
classification and was reported to the developer as an issue that "requires
investigation". The rule is reported on the ``html`` element, so it never
matched a content element.

The finding now goes to the editor with a hint: set the header layout of the
content element that introduces the page so its heading becomes the H1. If no
content element can show an H1, the page template has to render one.

Impact
======

Editors see the finding in the Accessibility module and count it in the page
module summary. It has no edit link, because it concerns the page as a whole.

.. index:: Backend, JavaScript, ext:a11y_by_default
