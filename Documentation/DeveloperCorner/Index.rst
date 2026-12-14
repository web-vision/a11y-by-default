.. _developer-corner:

=================
Developer Corner
=================

This section provides technical details for developers working on or with the extension.

.. _technical-implementation:

Technical implementation
==========================

The extension is built as a plain TYPO3 backend controller (not using
Extbase), registered via the ``#[AsController]`` attribute. It leverages
TYPO3 core's "View page" mechanism (``PreviewUriBuilder``) to obtain a
preview URL for the selected page, which the frontend JavaScript then loads
into a hidden iframe and scans in the browser; no scanning happens on the
server, and no results are ever persisted.

.. _developer-corner-classification:

Issue classification
----------------------

Findings are classified as **editor** or **developer** responsibility by
checking whether the offending HTML element correlates with content actually
delivered from the database, specifically the ``pages`` and ``tt_content``
tables for the current page (``ContentFactsService`` and
``IssueClassificationService``). If a match is found, the finding is
attributed to the editor who can fix it by editing that record; otherwise it
is attributed to the developer who maintains the Fluid template or CSS.

This correlation deliberately does **not** rely on markers or data attributes
added by ``fluid_styled_content``. It is derived from the actual database
content, so classification keeps working with custom or third-party content
rendering.

A link without matching text is correlated through its ``href``. Both the
rendered ``href`` and the one stored in the content element are resolved to
absolute URLs and compared as a whole, including query and fragment; only a
trailing slash of the path is ignored. Links stored as ``t3://`` references
or legacy page ids are not compared by ``href``, because their rendered URL is
only known to the frontend.

A few rules judge the page as a whole and report the ``html`` element, which
never correlates with a content element. Such a rule carries ``pageLevel``
in ``IssueClassificationService`` and keeps its own responsibility. This is
how ``page-has-heading-one`` stays with the editor.

The image text checks (``a11y-img-alt-*``, ``a11y-redundant-img-title``) are
part of the extension itself rather than of a scanning engine. They run on
the rendered preview after the selected engine has finished and check
``alt`` and ``title`` of every ``img`` element. The rendered image is matched
to its content element through the file name. ``ContentFactsService``
delivers the stored alternative text, title and file name of that file
reference, and the same rule is applied to them to decide between editor and
developer. See :ref:`users-manual-image-checks` for the rules and their
limitations.

.. _developer-corner-access:

Developer Corner access gate
-------------------------------

The **For developers** tab and its findings are only rendered when
``DeveloperCornerAccessService::hasAccess()`` returns ``true`` for the current
backend user: always for administrators and system maintainers, otherwise
only if the ``tx_a11ybydefault_developer_corner`` flag is set on the user
record or on one of its backend groups (see :ref:`configuration-developer-corner`).
Editors without this access only ever receive the editor-facing findings from
the controller: the developer-facing data is not included in the page
payload at all, not merely hidden with CSS.

.. figure:: ../Images/module-developer-view.png
   :alt: The "For developers" tab in the Accessibility module, showing
         severity-grouped findings such as "Links must have discernible text"
         and "Scrollable region must have keyboard access".
   :width: 100%

   The **For developers** tab, only visible to users with Developer Corner
   access.

.. _developer-corner-code-viewer:

Read-only markup viewer
--------------------------

Each finding shows the exact HTML markup that triggered it in a read-only
code viewer (the ``<a11y-code-viewer>`` custom element). It is built directly
on the CodeMirror packages TYPO3's backend already loads via its importmap,
combining ``EditorState.readOnly`` with ``EditorView.editable(false)`` so the
markup is displayed without a focusable, blinking-caret editor. Viewers mount
lazily via ``IntersectionObserver`` as their accordion panel is expanded, to
avoid paying for a CodeMirror instance per hidden finding.

.. _scanning-engines:

Scanning engines
-------------------

The extension bundles two scanning engines, both running client-side in the
browser against the rendered page:

1.  **axe-core** (default)
2.  **HTML CodeSniffer** (user-selectable per scan)

.. _compatibility-handling:

Compatibility handling
-------------------------

The extension supports both **TYPO3 v13** and **v14**. Where core APIs differ
between versions, the extension checks for availability at runtime rather
than branching on the version number. For example, the contextual
(side-panel) record edit route introduced in v14 is only wired up if
``ContextualRecordEditController`` exists.

.. _developer-corner-translations:

Translations
--------------

All user-facing labels are translated into every language officially
supported by the TYPO3 core, using standard XLIFF files under
``Resources/Private/Language/``. When adding new labels to ``locallang.xlf``,
``locallang_mod.xlf`` or ``locallang_db.xlf``, only the English source needs
updating manually; translations are expected to be contributed or maintained
through the usual TYPO3 localization tooling.

The findings themselves (their title and description) come from the scanning
engine rather than from these files. The module asks the engine for the
backend user's language:

*   axe-core loads the matching locale from
    ``Resources/Public/JavaScript/Vendor/axe-locales/``, which
    ``npm run build:vendor`` copies from the ``axe-core`` package.
*   HTML CodeSniffer uses its own translations for French, Italian,
    Japanese, Dutch and Polish. They are incomplete; messages they lack are
    shown in English.

For any other language, the engine reports in English.

.. _build-process:

Build process
===============

The frontend assets (TypeScript, built via Rollup) must be built before the
extension is used from a working copy. The project uses a ``runTests.sh``
script, the same one used by TYPO3 core, to manage the build environment.

.. code-block:: bash

   # Install dependencies
   ./Build/Scripts/runTests.sh -s npmInstall

   # Build assets
   ./Build/Scripts/runTests.sh -s buildJs

.. _testing:

Testing
=========

The extension follows TYPO3's testing standards, using the TYPO3 Testing
Framework for PHP and Jest for TypeScript.

PHP testing
-------------

.. code-block:: bash

   # Unit tests
   ./Build/Scripts/runTests.sh -s unit

   # Functional tests
   ./Build/Scripts/runTests.sh -s functional

JavaScript testing
---------------------

Unit tests for the TypeScript sources are located in
``Build/TypeScript/tests/``, mirroring the structure of
``Build/TypeScript/src/``.

.. code-block:: bash

   # Lint JavaScript
   ./Build/Scripts/runTests.sh -s lintJs

.. toctree::
   :maxdepth: 2
   :titlesonly:

   ExtendingTheScan
   ImageChecks
   FileNameConvention
   DecorativeImageRules
