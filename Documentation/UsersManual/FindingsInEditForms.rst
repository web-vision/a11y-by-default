.. _users-manual-findings-in-edit-forms:

=========================
Findings in the edit form
=========================

The edit forms show the accessibility findings of images where you fix them.
Both parts are only visible to backend users who may open the
**Accessibility** module. For everyone else the forms look as without this
extension.

.. _users-manual-findings-box:

The findings box of a content element
=====================================

Above the tabs of a content element that contains images, a box lists the
findings of these images. The images are checked again every time you open the
form, so the box always shows the saved state.

*   The box is yellow while there are findings and green when there are none.
*   Every finding names its severity as text and with an icon, the message and
    the image.
*   If a check could not run, the box says so and is never green.

Elements without images, new elements and nested records have no box.

.. _users-manual-reference-hints:

Image references
================

An image reference shows the same findings in two places:

*   A hint box above its fields, only when there is something to fix.
*   A badge per severity in the header of the reference, so you see the
    findings without opening it.

References marked as :ref:`decorative <users-manual-decorative-images>` are not
checked and show neither.

Integrators can switch off the hint box and the badges together with page
TSconfig::

   TCEFORM.sys_file_reference.tx_a11ybydefault_hints.disabled = 1

The hints reflect the last save; unsaved edits are not part of them.
