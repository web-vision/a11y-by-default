.. include:: /Includes.rst.txt

==========================================
Feature: #0000 - Mark images as decorative
==========================================

See :issue:`0000`

Description
===========

An image reference can be marked as decorative with the new toggle
**Decorative image**. The toggle is off for every image and is never set
automatically. While it is on, the field **Alternative text** is hidden.

Two site sets make the frontend use the toggle:

*   ``fgtclb/a11y-by-default`` for fluid_styled_content
*   ``fgtclb/a11y-by-default-bootstrap-package`` for the Bootstrap Package

An image marked as decorative is output with ``alt=""`` and without ``title``
and ``aria-hidden``. A site without one of the sets renders as before.

The accessibility scan respects the toggle:

*   The four rules for the texts of images skip decorative images.
*   The new rule ``a11y-img-decorative-ignored`` reports a decorative image
    that the page renders with an alternative text or without an ``alt``
    attribute (serious, developer).
*   The new rule ``a11y-img-alt-empty-not-decorative`` reports an image that
    is not marked as decorative but rendered with ``alt=""`` (serious, editor;
    developer when an alternative text is stored).
*   The module lists images marked as decorative in the group
    **Marked as decorative**. The group is no finding and does not change the
    state of the result.

When fgtclb/file-required-attributes is installed, a reference marked as
decorative is exempt from its required alternative text.

Impact
======

Nothing changes for a site until it adds one of the site sets and an editor
marks an image. Sites with their own image partial have to output the flag
themselves; the scan reports them with ``a11y-img-decorative-ignored``.

Extensions that read the content facts get the new key ``isDecorative`` for
every image. The two rules cannot be replaced through
``ModifyScanSettingsEvent::replaceRule()``.

.. index:: Backend, Frontend, TCA, TypoScript, ext:a11y_by_default
