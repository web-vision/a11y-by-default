.. _breaking-38:

=======================================================
Breaking: #38 - Vendor changed from WebVision to FGTCLB
=======================================================

Description
===========

The vendor of the extension changed from :php:`WebVision` to :php:`FGTCLB`.
The Composer package is now ``fgtclb/a11y-by-default`` and the PHP
namespace is :php:`FGTCLB\A11yByDefault`. The old names are not kept as
aliases. The extension key :file:`a11y_by_default` stays, and with it every
:file:`EXT:a11y_by_default/...` path, label reference, route and backend module
identifier.

Impact
======

Sites that require ``web-vision/a11y-by-default`` do not receive
version 2.0, because that package is abandoned. Code that uses a class,
ViewHelper namespace, Page TSconfig key or JavaScript module prefix of the old
vendor stops working: Event listeners for the extension's events are no longer
called, and overridden summary templates fail to resolve their ViewHelpers.

Affected installations
======================

All installations that

*   require ``web-vision/a11y-by-default``,
*   register listeners for the events of the extension,
*   override the summary template or its ViewHelpers,
*   override the backend templates with Page TSconfig, or
*   import the JavaScript modules of the extension.

Migration
=========

Replace the package and adapt the code that uses the old names. The steps
and the before/after snippets are listed in :ref:`upgrade-1-to-2`.

.. index:: Backend, PHP-API, TSConfig, JavaScript
