.. _configuration-decorative-site-sets:

===============================
Site sets for decorative images
===============================

The toggle **Decorative image** only stores the editor's decision. A site
set makes the website use it: an image marked as decorative is output with an
empty ``alt`` attribute, and without ``title`` and ``aria-hidden``. A site
without one of the sets renders its images as before.

.. list-table::
   :header-rows: 1
   :widths: 35 30 35

   *   - Site set
       - For
       - Overrides the partial
   *   - ``fgtclb/a11y-by-default``
       - fluid_styled_content
       - ``Media/Rendering/Image`` and ``Media/Type/Image``
   *   - ``fgtclb/a11y-by-default-bootstrap-package``
       - Bootstrap Package
         (15.0 and 16.x, TYPO3 13.4 and 14.3)
       - ``Media/Rendering/Image``

Adding a set
============

1.  Open the site configuration in **Site Management > Sites**.
2.  On the tab **Sets**, add the set that fits the site.
3.  Save and clear the caches.

The extension only suggests fluid_styled_content and Bootstrap Package, so it
does not install them. A set for an extension that is not installed has no
effect.

Both sets add their partial path to :typoscript:`lib.contentElement.partialRootPaths`
with a high index, so they replace the partial of the system extension or of
the Bootstrap Package and keep working next to the other sets of the site.

.. code-block:: typoscript

   lib.contentElement {
       partialRootPaths.1767360479 = EXT:a11y_by_default/Resources/Private/Partials/Frontend/FluidStyledContent/
   }

Linked and enlargeable images
=============================

An image that is the only content of a link is functional, never decorative:
with ``alt=""`` the link would have no accessible name (WCAG 2.4.4, 4.1.2).
The sets therefore ignore the flag for such an image and output the
alternative text as without the set. This applies when the file reference has
a link, and for fluid_styled_content also when :guilabel:`Behaviour > Enlarge
on click` is on.

fluid_styled_content does not pass the setting of the content element to the
partial ``Media/Rendering/Image``. The set therefore also ships
``Media/Type/Image``, a copy of the core partial that passes ``linked`` to the
rendering partial for the two linked cases. A site that overrides
``Media/Type/Image`` itself has to do the same, or the flag takes effect on
enlargeable images.

The Bootstrap Package partial only checks the link of the file reference
(``{file.link}``). This part is not covered by the tests of the extension.

Sites with their own image partial
==================================

A site that renders images with its own partial has to output the flag
itself, and has to keep the alternative text of linked images. The column is ``tx_a11ybydefault_decorative`` of the file reference:

.. code-block:: html

   <f:if condition="{file.properties.tx_a11ybydefault_decorative}">
       <f:then>
           <f:image image="{file}" alt="" width="{dimensions.width}" height="{dimensions.height}" />
       </f:then>
       <f:else>
           <f:media file="{file}" alt="{file.alternative}" title="{file.title}"
                    width="{dimensions.width}" height="{dimensions.height}" />
       </f:else>
   </f:if>

Use ``f:image`` for the decorative branch. ``f:media`` treats an empty
``alt`` as not given and falls back to the alternative text of the file
metadata, so the image would be announced after all. The scan reports a site
that ignores the flag, see :ref:`developer-decorative-rules`.

Alternative text required by file-required-attributes
=====================================================

If `fgtclb/file-required-attributes <https://github.com/fgtclb/typo3-file-required-attributes>`__
is installed and requires the ``alternative`` of images, it hides a file
reference without an alternative text. This extension takes the alternative
text out of the required columns of a reference that is marked as decorative,
so such a reference stays visible. Nothing has to be configured.

*   The toggle is read from the data that is saved. When a save leaves the
    toggle out, for example an import, the list module or a command line
    call, the stored value is read. That needs file-required-attributes
    3.1 or newer, which tells the id of the reference with its event; older
    versions cannot be installed together with this extension.
*   The toggle is no exclude field. Every editor who may edit file
    references sees and saves it, so a save by an editor with fewer
    permissions cannot drop the flag.
*   The metadata of the file has no toggle. When ``alternative`` is required
    for images, the metadata of a file that is only used decoratively still
    need an alternative text.
