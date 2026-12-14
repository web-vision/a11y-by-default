.. _feature-47:

=====================================================================
Feature: #47 - Module access for the summary and new severity colours
=====================================================================

Description
===========

The summary above the **Page** module is now bound to the permission of the
Accessibility module. It is rendered only for backend users who may open the
module :php:`web_a11y_by_default`: administrators and users whose own
permissions or group permissions contain the module. The check is made by the
new service :php:`FGTCLB\A11yByDefault\Backend\A11yModuleAccess`, which asks
the core :php:`ModuleProvider`. Without the permission, no JavaScript is
loaded, no scan runs and the content facts are not collected. As the module is
available in the live workspace only, the summary is hidden in a workspace
as well.

The badges of the severities use a new colour scale: critical is red, serious
is orange, moderate is yellow and minor stays grey. The orange of the
severity "serious" is the extension's own variant, defined in
:file:`Resources/Public/Css/severity.css`. White text on it has a contrast of
4.61:1, in the light and in the dark mode. Frames and callouts keep their
colours: yellow with findings, green without. The stylesheet is registered
for the whole backend in :file:`ext_localconf.php`, so the edit forms show the
orange as well. The class names of a severity
are taken from :php:`FGTCLB\A11yByDefault\PageCheck\FindingPresentation` in
PHP and from :file:`Severity.ts` in TypeScript.

The module content is now wrapped in a :html:`<main>` landmark, and the status
of the scan above the Page module is a live region (:html:`role="status"`).

Impact
======

Backend users who see the summary today without the module permission do not
see it any more. Administrators grant the module **Web > Accessibility** to
the backend user groups of the editors who should keep seeing it.

The serious severity is no longer yellow but orange, and the moderate severity
is yellow instead of blue. Custom CSS that targets :css:`.text-bg-info` or
:css:`.text-bg-warning` inside the extension's output for this purpose needs
to be adapted.

.. index:: Backend, PHP-API, JavaScript
