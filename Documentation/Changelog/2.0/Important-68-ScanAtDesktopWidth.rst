.. _important-68-scan-at-desktop-width:

=======================================================
Important: #68 - The page is scanned at a desktop width
=======================================================

Description
===========

The scan loaded the page into a hidden frame of one pixel by one pixel. The
page was laid out for that width: it used its smallest breakpoint, and text
ran out of its container, often onto a background other than the one of its
section. axe-core could not determine the background colour of such text and
listed it as "Needs review" instead of judging its contrast.

The hidden frame now has a size of 1280 by 800 pixels and stays outside the
visible area of the backend. This applies to the **Accessibility** module and
to the summary in the **Page** module.

Impact
======

The findings follow the layout visitors see on a desktop screen. After the
update a page usually shows fewer findings that need review and more contrast
violations, which were hidden among them before. Findings that only occur on
a small screen are not reported.

.. index:: Backend, JavaScript, ext:a11y_by_default
