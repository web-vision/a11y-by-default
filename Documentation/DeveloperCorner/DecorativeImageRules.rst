.. _developer-decorative-rules:

===========================
Rules for decorative images
===========================

The scan knows two rules about the decorative flag of an image reference. Both
are reported as **serious**, are classified in
:php:`FGTCLB\A11yByDefault\Service\IssueClassificationService` and are not
part of :php:`ModifyScanSettingsEvent::REPLACEABLE_RULES`; an extension cannot
replace them (see :ref:`extending-the-scan-replace`).

.. list-table::
   :header-rows: 1
   :widths: 30 20 50

   *   - Rule
       - Responsibility
       - Reported when
   *   - ``a11y-img-decorative-ignored``
       - Developer
       - The image is marked as decorative, but the page renders it with an
         alternative text or without an ``alt`` attribute. The template
         ignores the flag. An axe-core finding ``image-alt`` on the same
         image goes to the developer as well.
   *   - ``a11y-img-alt-empty-not-decorative``
       - Editor, developer when an alternative text is stored
       - The image is not marked as decorative, but the page renders
         ``alt=""``. axe-core and HTML CodeSniffer take that as decorative and
         report nothing. With a stored alternative text the template discards
         it, which is the developer's task.

An image rendered with ``alt=""`` or ``role="presentation"``/``role="none"``
that is marked as decorative is correct and reported by nothing. The four
rules for the texts of images skip images marked as decorative.

Images marked as decorative are no finding of the scan. The result of the
module carries them as ``decorativeImages`` (content element, file name and
source of each rendered image), and the module lists them in the group
**Marked as decorative** without changing the state of the result.

Where the rules run
===================

The logic lives in one TypeScript module,
``Build/TypeScript/src/checks/DecorativeImageRules.ts``:

*   **axe-core:** the module registers both rules as axe custom rules with
    ``axe.configure({ checks, rules })`` in ``AxeEngine`` before the run, so they
    are part of the axe result.
*   **HTML CodeSniffer:** it has no custom rules. ``ScanRunner`` runs
    ``DecorativeImageCheck`` after the engine, the same way ``ImageRulesCheck``
    runs.

The module scan and the summary above the page module share the code. The
summary always scans with axe-core.

The flag comes from :php:`ContentFactsService`: every image fact has
``isDecorative``, read from the file reference. The scan matches a rendered
image with its reference by file name: the last path segment of the ``src``
(without query and fragment) has to equal the name of the original file or of
one of its processed files (``csm_<name>_<hash>.<ext>``) completely. This gives
the known limits:

*   A file referenced twice with different flags counts as not marked, and a
    finding on it goes to the developer.
*   ``sys_language_uid`` is ignored.
*   Images outside ``tt_content`` (page header, template images, carousels)
    have no reference of their own. When one of them uses the same file as a
    reference in a content element, it inherits the flag of that reference.
*   Two different files with the same name in different folders cannot be
    told apart.

Alternative text required by file-required-attributes
=====================================================

:php:`FGTCLB\A11yByDefault\EventListener\SkipRequiredAlternativeForDecorativeReference`
listens to ``FGTCLB\FileRequiredAttributes\Event\PostRequiredFieldCheckEvent``.
It is registered in ``Configuration/Services.php`` only when that event class
exists, because a listener for a missing class would break the container.
