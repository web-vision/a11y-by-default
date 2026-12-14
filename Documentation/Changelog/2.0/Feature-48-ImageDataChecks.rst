.. _feature-48:

================================
Feature: #48 - Image data checks
================================

Description
===========

The extension checks the image data of every page, always and without a
switch. It reports an image whose alternative text

*   is missing,
*   is meaningless, for example a file name, a camera name or "Photo of",
*   repeats in the title.

Decorative images are exempt. The findings are counted with the findings of
the scan and shown in two places:

*   The details of the summary above the page module list them as
    **Image data**, grouped per content element and sorted by severity, each
    with its severity as text and icon and a button to edit the image where the
    editor may.
*   The module shows them with the findings of the rendered page, and the edit
    forms show them where the editor fixes them (see :ref:`feature-46`).

A check that could not run is reported as one finding that needs review, so a
page is never shown as free of findings when the image data was not checked.
When the scan fails, the list says so.

With :confval:`disableBuiltInImageRules <confval-disablebuiltinimagerules>`
(default: on) the image data checks replace the four image text rules of the
page scan for the images whose stored texts show the defect and which the
image data checks list themselves, so such a defect is listed once. The page
scan keeps its findings for images without a content element (page
properties, news records, the page template), for images whose stored texts
are fine while the rendered page is not, for images the image data checks do
not list, and for all images when the image data checks could not be loaded.
The check for meaningless alternative texts recognises introductions like
"Bild:", "Ein Foto von" or "The picture shows" in German and English,
whatever the language of the record.

Impact
======

Editors with access to the accessibility module see the image findings in the
page module without further configuration. The findings come from the route
:php:`a11y_by_default_page_issues`, which is registered as an issue provider
with the identifier ``image-check``; their rule ids start with
``image-check/``. The summary also dispatches the new browser event
``a11y-by-default:scan-failed`` when its scan fails.

A provider that replaces a rule through
``ModifyScanSettingsEvent::replaceRule()`` takes over only the nodes of the
rule with a ``contentElementUid`` and ``dataAvailable: false`` whose image it
reports itself, with a node of the same ``contentElementUid`` and the file
name in ``imageCheck.fileName``; the scan keeps all other nodes of the rule.
Redundant prefixes added through
``BeforeSuspiciousAltTextConfigurationEvent`` apply to the records of every
language.

.. index:: Backend, JavaScript, ext:a11y_by_default
