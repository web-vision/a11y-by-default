.. _users-manual:

=============
User's Manual
=============

This section describes how to use the Accessibility Checker in the TYPO3 backend.

.. _accessing-the-module:

Accessing the module
======================

Once installed and activated, you will find a new module **Accessibility** in
the **Web** section of the backend.

1.  Click on the **Accessibility** module.
2.  Select a page from the page tree on the left.

If you cannot see the module at all, ask your administrator to grant your
backend user or group access to it (:ref:`installation-next-steps`).

.. _running-a-scan:

Running a scan
===============

The scan starts automatically as soon as you select a page. The module renders
the page through TYPO3's "View page" mechanism, the same technique used for
page previews, so the result reflects exactly what you would see as a
visitor with your own access rights, inside your current backend session. You
can re-run the scan at any time with the **Run Accessibility Scan** button, for
example after switching the scanning engine.

.. _users-manual-pages-not-checked:

Pages that are not checked
==========================

Some pages have no content of their own to check. For them the module shows a
notice instead of the scan, and you select the page that has the content.

*   **Folders, spacers and other pages without frontend:** the notice asks you
    to select another page in the page tree. A page counts as without frontend
    when TYPO3 offers no **View** button for it, or when its page type no
    longer exists, like the former recycler.
*   **Shortcuts:** the notice links to the page the shortcut leads to. Select
    the link to check that page, in the same language. In TYPO3 13 a shortcut
    to a random subpage has no link: check its subpages.
*   **Mount points** that show the content of the mounted page: the notice
    links to the mounted page. A mount point that shows its own content is
    checked like any page.
*   **Links:** the notice names the file, the e-mail address, the external
    address or the telephone number the page links to, or links to the linked
    page.

When the notice cannot name the target, for example because the page it leads
to was deleted, it says so. Fix the page properties in that case.

.. _users-manual-language:

Choosing the language
=====================

If the page is translated, the top right of the module offers a language
selection. The module scans the page in the language you select, and lists the
image data findings of that language. Above the list, the text "Scanned
language" names it.

*   Only languages the page is translated to, that are enabled in the site and
    that you may access are offered, besides the default language. A hidden or
    scheduled translation is offered as well, so you can check it before it
    goes live. A page without translations has no selection.
*   The module remembers your selection. If it is no longer available, for
    example for another page, the module scans the default language.
*   On TYPO3 14 the selection is shared per page with the **Page**, **List**
    and **View** modules: selecting a language here, or following the link of
    the summary above the **Page** module, switches them to that language as
    well. On TYPO3 13 the module keeps a selection of its own.
*   Findings in other languages that you may access are not hidden silently.
    Above the results the module says how many there are, for example "2 more
    findings in other languages". Select the language to see them.
*   A translation can show content elements of the default language that are
    not translated (or whose translation is hidden), depending on the site
    configuration. Their images are on the scanned page, so their findings are
    listed for the selected language, with the note "Comes from the default
    language record, no visible translation exists. Fix it there." The edit
    button opens the record in the default language. Translate the content
    element to give the language a text of its own.

.. _users-manual-engines:

Choosing a scanning engine
============================

Use the **Scanning engine** dropdown to pick which engine performs the scan:

*   **axe-core** (recommended, selected by default) checks the page against
    the WCAG guidelines with an actively maintained, industry-standard engine.
    It produces very few incorrect warnings, so almost everything it reports
    is worth acting on.
*   **HTML CodeSniffer** checks similar guidelines with an older, less refined
    method. It can occasionally catch issues axe-core misses, but also
    produces many more results that need a closer manual look. Use it only
    for a second opinion, not as your main scan.

.. _viewing-results:

Viewing results
=================

By default, every editor sees the same view: results grouped into four
severity levels (**Critical**, **Serious**, **Moderate** and **Minor**), with
a filter row that lets you show or hide each severity. Each severity group
can be expanded to a list of findings.

.. figure:: ../Images/editor-view-no-developer-tab.png
   :alt: The default Accessibility module view, showing only the
         editor-relevant findings, with no separate tab for developer
         findings.
   :width: 100%

   The default view: severity filters and the findings that apply to the
   currently logged in editor.

Below the violations, a separate **Needs review** section lists findings the
scanning engine could not automatically classify as passing or failing;
these always need a manual look.

.. _users-manual-finding-details:

Expanding a finding
=====================

Each finding can be expanded further to show:

*   a plain-language description of the problem and how to fix it,
*   who is responsible for fixing it (see :ref:`users-manual-classification`),
*   a button to jump directly to editing the affected content element, where
    the finding is linked to editable content,
*   the exact HTML markup that triggered the finding, shown in a read-only
    code viewer.

.. figure:: ../Images/module-editor-view-codeviewer.png
   :alt: An expanded accessibility finding, showing its description, a button
         to edit the affected content element, and the offending HTML markup
         in a read-only code viewer.
   :width: 100%

   An expanded finding, with its fix hint, an edit shortcut, and the
   offending markup.

.. _users-manual-classification:

Who is responsible for a finding
===================================

Every finding is classified as something an **editor** can fix by editing
page or content element fields, or something a **developer** has to fix in
the Fluid template or CSS. The classification looks at whether the offending
markup actually correlates with content stored in the ``pages`` or
``tt_content`` tables. See :ref:`developer-corner-classification` for the
technical details.

*   **Typically editor-fixable,** as long as the finding lies in a content
    element rather than in the page template:

    *   images: a missing alternative text (``image-alt``,
        ``input-image-alt``, ``area-alt``) or one that repeats the caption
        (``image-redundant-alt``). Images whose alternative text is too short,
        starts with "Photo of", is a file name or is repeated in the title
        (see :ref:`users-manual-image-checks`) belong here too when the stored
        texts show the problem;
    *   headings: a level that skips a step (``heading-order``) or a heading
        without text (``empty-heading``);
    *   links without a text that names their target (``link-name``);
    *   the text of a content element: a broken list (``list``, ``listitem``,
        ``definition-list``), a header cell without text
        (``empty-table-header``), a table header without data cells
        (``th-has-data-cells``), a table summary that repeats the caption
        (``table-duplicate-name``) or an invalid language mark
        (``valid-lang``);
    *   media: a video without a title (``frame-title``) or sound that plays
        automatically (``no-autoplay-audio``).

    The hint of such a finding also names the case in which the template
    causes it.
*   **Always editor-fixable in the element "Plain HTML":** its markup is not
    cleaned up like the text of other content elements, so whoever writes it
    answers for every finding in it, whatever the rule.
*   **Always editor-fixable:** a page without a main heading
    (``page-has-heading-one``). Edit the content element that introduces the
    page and set its header layout so its heading becomes the H1. The finding
    has no edit link, because it concerns the page as a whole. If no content
    element can show an H1, ask a developer to have the page template render
    one.
*   **Always developer-fixable:** everything the text of a content element
    cannot contain, because the rich text editor removes or masks it when the
    text is saved: roles, ARIA attributes and ``tabindex``, form fields and
    buttons, embedded objects and graphics. Further the structure of the page
    template, such as landmarks (``landmark-one-main``, ``region``), a skip
    link (``bypass``), the title and the language of the page
    (``document-title``, ``html-has-lang``, ``html-lang-valid``), the
    ``headers`` and ``scope`` attributes the table template sets, captions of
    media, and the CSS, such as the color contrast (``color-contrast``).

This classification is shown for every finding regardless of your
permissions; the optional Developer Corner, described next, only changes how
many of the developer-fixable findings you get to see.

.. _users-manual-image-checks:

Checks for image texts
======================

Besides the scanning engine's own rules, the extension checks the
alternative text and the title of every image on the page. Neither axe-core
nor HTML CodeSniffer has these rules, so they run with both engines, in the
module and in the page module hint.

.. list-table::
   :header-rows: 1
   :widths: 30 15 55

   *   - Rule
       - Severity
       - Reported when
   *   - ``a11y-img-alt-filename``
       - Serious
       - The alternative text is the file name, with or without extension,
         ends with an image file extension such as ``.jpg``, or is a camera
         name such as ``IMG_1234`` or ``DSC01234``.
   *   - ``a11y-img-alt-too-short``
       - Minor
       - The alternative text has fewer than five characters.
   *   - ``a11y-img-alt-redundant-prefix``
       - Minor
       - The alternative text starts with words such as "Photo of", "Image
         of", "Foto von" or "Bild:", or consists of such a word only. Screen
         readers already announce that it is an image.
   *   - ``a11y-redundant-img-title``
       - Minor
       - The title is identical to the alternative text, so screen readers
         may read the same text twice.

To fix a finding, open the content element, go to the image settings and
describe what the image shows or what it does. Remove a title that only
repeats the alternative text, or change it so it adds information.

Good to know:

*   Differences in upper and lower case and in spacing are ignored:
    "Red bicycle" and " red  bicycle" count as identical.
*   A title that contains the alternative text plus more words is accepted.
*   Images without alternative text, or with an empty one for decorative
    images, are not checked here. A missing alternative text is reported by
    the engine (``image-alt``).
*   The words for the "Photo of" check are English and German. Alternative
    texts in other languages are only checked for length, file names and
    repeated titles.
*   The minimum length counts characters. In languages such as Chinese or
    Japanese a meaningful text can be shorter than five characters and still
    be reported.
*   Each affected image is listed as a finding of its own, so every image
    gets its own edit button. One image can show up under several rules.
*   A finding goes to the editor when the texts stored for the image in the
    content element (or, if empty there, in the file's metadata) show the
    same problem. When the stored texts are fine but the page still shows the
    problem, the template changes the texts, for example by using the file
    name as alternative text or copying it into the title, and the finding
    goes to the developer.
*   Only images of content elements (``tt_content``) can be checked against
    the stored texts. Images from page properties, news records or other
    records are always reported as a developer finding, as with missing
    alternative text.
*   With the default value of
    :confval:`disableBuiltInImageRules <confval-disablebuiltinimagerules>`,
    a finding whose stored texts show the problem is listed once, by the
    image data checks, instead of by these rules, as soon as the image data
    checks list the image. Images without a content element, template
    defects and images the image data checks do not list are still listed by
    these rules.
*   Only the ``title`` attribute of the image itself is checked. A ``title``
    on a link that surrounds the image is not compared.
*   The stored texts are the ones of the scanned language: of its content
    elements, of content elements in "all languages", and of the content
    elements of the default language the scanned page shows.

.. _users-manual-developer-corner:

Optional: developer findings
===============================

The screenshot above is what every editor sees by default. Backend users or
groups can additionally be granted access to the **Developer Corner**
(:ref:`configuration-developer-corner`), an optional permission that reveals
the technical, template-facing findings that most editors do not need.

Once granted, the module splits its results into a **For editors** and a
**For developers** tab, each with its own severity counts.

.. figure:: ../Images/module-developer-view.png
   :alt: The "For developers" tab in the Accessibility module, showing
         severity-grouped findings such as "Links must have discernible text"
         and "Scrollable region must have keyboard access".
   :width: 100%

   With Developer Corner access, an additional **For developers** tab
   appears next to the default editor findings.

See :ref:`developer-corner` for the technical background on this optional
access gate.

.. _users-manual-page-layout-hint:

Page Layout hint
==================

When working in the **Page** module, a hint banner appears above the page
content whenever accessibility issues were found on the current page. It
summarizes the number of issues per severity and links directly into the
Accessibility module for that page.

.. figure:: ../Images/pagelayout-hint.png
   :alt: A hint banner above the Page module content, listing "2x serious"
         and "2x moderate" with a "Check Accessibility" button.
   :width: 100%

   The Page module hint for a page with open accessibility findings.

Pages without content of their own, such as folders, shortcuts, links and
mount points that show another page, have no hint
(:ref:`users-manual-pages-not-checked`). A folder, a spacer and a mount point
get one line that says why there is nothing to check.

.. _users-manual-access:

Who sees the results
====================

The hint above the **Page** module and the Accessibility module itself follow
the same permission: the module permission of the backend user or of one of
the user's groups. Administrators always have it. For everyone else, an
administrator grants the module **Web > Accessibility** in the **Access Rights**
tab of the backend user group or the backend user.

A user without that permission sees no hint above the Page module, and the
extension does not run a scan for that user.

In a workspace the module and the hint above the Page module are only
available when your administrator has switched them on for workspaces. Then
the module, the hint and the findings in the edit forms cover the content of
that workspace: the versions you see in the Page module are the ones that are
checked, not the published ones.

Severities are marked by colour, text and icon: critical is red, serious is
orange, moderate is yellow and minor is grey. The colour never carries the
meaning alone, every badge names the severity as text.

.. _users-manual-limitations:

Limitations
=============

The Accessibility module provides automated assistance only; it does not
replace a full audit by qualified accessibility auditors, which is required
before a page can officially be certified as accessible. See
:ref:`introduction-disclaimer`.

.. toctree::
   :hidden:

   DecorativeImages
   AiAltText
   FindingsInEditForms
   ImageFindingsInPageModule
   TextContrast
