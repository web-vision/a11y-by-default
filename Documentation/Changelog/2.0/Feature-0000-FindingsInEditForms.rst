.. _feature-0000-1797400000:

=======================================
Feature: #0000 - Findings in edit forms
=======================================

See issue #0000

Description
===========

The edit forms of content elements now show the accessibility findings of
images where the editor can fix them:

*   A box above the tabs of a content element lists the findings of its
    images, freshly checked on every load. It is yellow with findings and green
    without.
*   An image reference shows a hint box above its fields and a badge per
    severity in its header.

The box replaces the core tab containers by subclasses, one per supported core
version (:php:`Core13/` and :php:`Core14/`). Users without access to the
accessibility module get the core containers and see none of it. Decorative
images are not checked.

Impact
======

Editors with access to the accessibility module see findings in the edit
forms. The hint box and the badges are switched off together with the page
TSconfig option
:typoscript:`TCEFORM.sys_file_reference.tx_a11ybydefault_hints.disabled = 1`.

.. index:: Backend, FormEngine, TCA, ext:a11y_by_default
