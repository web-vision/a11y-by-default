.. _important-00-whole-link-comparison:

==========================================================================
Important: #00 - Links are attributed to content elements by the whole URL
==========================================================================

Description
===========

A link finding such as ``link-name`` was attributed to a content element when
one of the two link targets merely contained the other. The site logo linking
to ``/en/`` was therefore handed to the editor of any content element on the
page that linked to a URL containing ``/en/``.

Link targets are now resolved to absolute URLs and compared as a whole. Only a
trailing slash of the path is ignored.

Impact
======

Template links, for example a logo or a navigation link without text, stay
with the developer. A content element only receives a link finding when it
contains a link with the same target or the same text.

.. index:: Backend, JavaScript, ext:a11y_by_default
