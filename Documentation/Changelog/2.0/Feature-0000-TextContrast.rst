.. _feature-0000:

=====================================================
Feature: #0000 - Contrast of text in images
=====================================================

Description
===========

The extension can check the contrast of text that is part of an image, for
example a banner with a headline. The feature is optional and off by default.
It is switched on with
:confval:`features.textContrast <confval-features-textcontrast>` in the
extension configuration, and it needs the PHP extension GD.

A vision model only locates the lines of text and the colour of their glyphs.
The contrast itself is measured from the pixels of the image, never taken from
the answer of the model. Each line is rated: below 3:1 it is a warning, from
3:1 to below 4.5:1 a note (sufficient only if the text is displayed large), and
from 4.5:1 on it is fine. Logos are exempt. Lines that cannot be measured, for
example on a transparent background, become a note with the reason. The check
never reports an error.

The check runs on a click only, never automatically, because every run is a
paid request to the provider configured for the AI alt text. It is offered
in the metadata form of an image, in the context menu of the file list and in
the "..." menu of its rows. The result opens in a dialog. SVG files are not
checked, their text is markup.

The result is stored per file in the table
:sql:`tx_a11ybydefault_text_contrast`, valid for the hash and modification
time of the file. The table is the one exception to the rule that the
extension stores no scan data, see :file:`AGENTS.md`. The row of a deleted file
is removed with it.

The AJAX routes :php:`a11y_by_default_text_contrast_show` (GET) and
:php:`a11y_by_default_text_contrast_analyze` (POST) answer with HTTP 404 while
the switch is off or GD is missing, and with HTTP 403 for a backend user
without access to the accessibility module.

Impact
======

Without the switch nothing changes: no button, no JavaScript, routes that
answer 404.

The check is available to the backend users who may open the accessibility
module. Starting a check also needs read access to the file, a writable file
mount and the right to edit :sql:`sys_file_metadata`; viewing a stored result
needs read access and the file mount.

When the switch is on but GD is missing, the feature stays off. Administrators
see a hint in the metadata form of an image, and the report module of
EXT:reports, if it is installed, shows a status entry. Clear all caches after
changing the switch, because the form configuration is built from it.

.. index:: Backend, FAL, ext:a11y_by_default
