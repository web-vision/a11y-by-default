.. _extending-the-scan:

====================
Extending the scan
====================

Other extensions can extend what the Accessibility module and the summary
above the page module report, without changing this extension. Three things
can be added or changed through the PSR-14 event
:php:`FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent`:

*   **Issue providers:** URLs the browser fetches in addition to its own scan.
    They deliver findings that cannot be found in the rendered HTML, for
    example a check of the stored records.
*   **Classification rules:** the decision whether a finding has to be fixed
    by an editor or a developer, and the hint shown with it.
*   **Replaced rules:** image checks of this extension that a provider takes
    over with a check of its own.

After each scan the browser additionally dispatches an event that other
backend JavaScript can listen to (:ref:`extending-the-scan-browser-event`).
Extensions can also add their own content to the summary above the page
module (:ref:`extending-the-scan-summary`).

.. _extending-the-scan-event:

The PSR-14 event
==================

The event is dispatched once per scan that a request prepares: when the
page module shows the summary and when the Accessibility module is opened. In
the language comparison view of the page module every language column has a
summary and a scan of its own, so the event is dispatched once per column.
It has these methods:

``getPageUid(): int``
    The page that is going to be scanned. It is ``0`` in the Accessibility
    module while no page is selected. A listener should then register
    nothing, because there is nothing to scan.

``getRequest(): ServerRequestInterface``
    The current backend request, for example to read the backend user or the
    site.

``getLanguage(): ?int``
    The language of the column in the language comparison view of the page
    module. A provider then delivers only the issues of this language and of
    records in "all languages" (``-1``), for example by putting the language
    into its URL. It is ``null`` everywhere else.

``getLanguagesInView(): array``
    The languages of all columns of the language comparison view that have a
    summary, the one of :php:`getLanguage()` among them. Empty where
    :php:`getLanguage()` is ``null``.

``addIssueProvider(string $identifier, string $url): void``
    Registers an issue provider (:ref:`extending-the-scan-providers`). The
    identifier is shown to the editor if the provider fails. Registering the
    same identifier again replaces the URL.

``getIssueProviders(): array``
    The registered providers as ``identifier => url``.

``addClassificationRule(string $ruleId, string $responsibility, string $hint, ?string $developerHint = null): void``
    Registers a classification rule (:ref:`extending-the-scan-classification`).
    ``$responsibility`` must be ``editor`` or ``developer``, otherwise an
    :php:`FGTCLB\A11yByDefault\Exception\InvalidScanSettingException`
    (code ``1797005237``) is thrown.

``getClassificationRules(): array``
    The registered rules.

``replaceRule(string $ruleId, string $providerIdentifier): void``
    Hands an image check of this extension over to a provider
    (:ref:`extending-the-scan-replace`). Rules other than the ones listed in
    :php:`ModifyScanSettingsEvent::REPLACEABLE_RULES` throw an
    :php:`FGTCLB\A11yByDefault\Exception\InvalidScanSettingException`
    (code ``1797005238``). Replacing the same rule again replaces the
    provider.

``getReplacedRules(): array``
    The replaced rules as ``rule id => provider identifier``.

.. _extending-the-scan-providers:

Issue providers
=================

A provider is a URL that returns the findings as JSON. The browser requests
all providers at the same time as it scans the rendered page, with these
settings:

*   method ``GET``, header ``Accept: application/json``
*   credentials of the same origin (``credentials: 'same-origin'``), so the
    backend session cookie is sent. Use a URL on the backend host, for
    example one built with the backend ``UriBuilder``.
*   a timeout of 15 seconds

The provider has to check the access of the backend user itself. An AJAX
route only requires a logged-in backend user: neither the access to the
page nor the module access of this extension is checked. For example, call
:php:`BackendUtility::readPageAccess($pageUid, $backendUser->getPagePermsClause(Permission::PAGE_SHOW))`
and return an empty array or an error status if the user may not see the
page.

The browser requests the providers on every view of the page module (the
summary scans automatically) and on every scan in the Accessibility module.
The endpoint therefore has to be fast and free of side effects, which is
what a ``GET`` request has to be anyway.

The response is a JSON array of issues, the same structure the scanning
engines produce. An empty array means: no findings.

.. code-block:: json

   [
     {
       "id": "my-ext/record-title-missing",
       "impact": "serious",
       "description": "A record has no title.",
       "help": "Records need a title",
       "helpUrl": "https://example.com/help/record-title",
       "tags": ["my-ext"],
       "nodes": [
         {
           "html": "<h2></h2>",
           "target": ["#c42 > h2"],
           "contentElementUid": 42,
           "dataAvailable": false,
           "record": { "table": "tx_myext_item", "uid": 7 }
         }
       ]
     }
   ]

Required fields of an issue:

``id``
    String. The rule id. It selects the classification rule.

``impact``
    One of ``minor``, ``moderate``, ``serious``, ``critical``.

``description``, ``help``
    Strings.

``helpUrl``
    String, either empty or starting with ``http://`` or ``https://``.

``tags``
    Array of strings, may be empty.

``nodes``
    Array of node objects, may be empty. A node has the required fields
    ``html`` (string) and ``target`` (array of strings). Optional fields:

    ``contentElementUid``
        Number. The uid of the content element the finding belongs to. See
        :ref:`extending-the-scan-classification`.

    ``dataAvailable``
        Boolean. ``true`` if the data needed to fix the finding is not
        available to the editor (see below).

    ``record``
        Object with ``table`` (string matching ``[a-z0-9_]+``) and ``uid``
        (positive integer). The record that holds the finding.

.. important::

   Optional fields must be **omitted**, never sent as ``null``. A ``null``
   value is invalid.

A provider counts as **failed** if the request fails (network error,
timeout), the response status is not 2xx, the body is not valid JSON, or
**any** entry of the array is invalid. In this case none of its issues is
used. The Accessibility module and the summary above the page module then
show a notice naming the provider ("Additional checks could not be loaded:
..."). Neither reports "no problems found" while a provider failed. The
scan with the other sources continues in every case.

Provider issues are never removed by replaced rules, and they are listed
together with the findings of the scanning engines in the same severity
groups.

.. _extending-the-scan-classification:

Classification rules
======================

A rule decides who has to fix the findings with a given ``id``. It is
registered for all sources, including engine findings and the image checks
of this extension.

*   ``$responsibility``: ``editor`` or ``developer``.
*   ``$hint``: the text shown with the finding. It can be a language label
    reference (``LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key``),
    which the Accessibility module resolves in the language of the backend
    user, or plain text.
*   ``$developerHint``: optional. For editor rules, the hint shown instead
    if the finding turns out to be a developer task.

Rules of this extension cannot be overridden: if a rule is registered with
the id of a built-in rule, the built-in rule is used.

.. warning::

   Register an **editor** rule for every rule id of your provider that an
   editor can fix. Findings without a rule show a generic hint and are only
   listed in the developer view of the Accessibility module. For backend
   users without access to the developer corner, the summary above the page
   module only shows findings with an editor rule, so editors never see the
   findings of a provider without one.

An **editor** rule only leads to an editor finding if a node of the issue
carries a ``contentElementUid`` and does not have ``dataAvailable: true``.
The first node with a ``contentElementUid`` is used. Otherwise the finding is
treated as a developer finding and shows the ``$developerHint`` (or the
``$hint``). For an editor finding the module shows an edit button:

*   without ``record`` it opens the ``tt_content`` record with the given
    ``contentElementUid``,
*   with ``record`` it opens that record, for example an extension's own
    table.

Without ``record`` the label of the button names the content element uid.
With a ``record`` of the table ``tt_content`` it names the uid of that record
in the same way, with a ``record`` of any other table it reads "Edit record".
In all cases a provider that wants editors to fix its findings has to send a
``contentElementUid`` with the node, even if ``record`` points elsewhere.

.. _extending-the-scan-replace:

Replacing rules
=================

An extension that checks images on its own, for example on the stored file
references, can take over one of the image checks of this extension with
``replaceRule()``. The replaceable rules are ``a11y-redundant-img-title``,
``a11y-img-alt-too-short``, ``a11y-img-alt-redundant-prefix`` and
``a11y-img-alt-filename``. The findings of **axe-core** and **HTML
CodeSniffer** cannot be replaced.

The provider takes over the findings that come from the stored data of the
images it reports. The scan drops a node of a replaced rule only when it
carries a ``contentElementUid`` and ``dataAvailable: false`` and the provider
delivered a node for the same image: the same ``contentElementUid`` and the
file name of the image (the name of the original file, without path) in
``imageCheck.fileName``. Any finding of the provider for that image counts,
whatever its rule. The scan keeps the nodes of images without a content
element, the nodes with ``dataAvailable: true``, whose stored texts are fine
while the rendered page is not (a template defect), and the nodes of images
the provider does not report. A finding whose nodes are all dropped
disappears.

.. code-block:: json
   :caption: A provider node that takes over the image a.jpg of content element 7

   {
       "html": "<img src=\"a.jpg\" alt=\"\">",
       "target": [],
       "contentElementUid": 7,
       "dataAvailable": false,
       "imageCheck": {"fileName": "a.jpg"}
   }

A replaced rule is only reduced when its provider delivered. If the provider
fails, the rule reports all its findings as usual, so the images are never
left unchecked. A replacement naming a provider that is not registered is
ignored. Findings of issue providers are never removed; a provider decides on
its own what it reports.

.. _extending-the-scan-example:

Example
=========

The listener registers a provider, a rule for its findings and lets the
provider take over one image check. Without a selected page it registers
nothing. The provider URL is an AJAX route of the extension, built with the
backend ``UriBuilder``.

.. code-block:: php
   :caption: EXT:my_ext/Classes/EventListener/ExtendA11yScan.php

   <?php

   declare(strict_types=1);

   namespace MyVendor\MyExt\EventListener;

   use FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent;
   use TYPO3\CMS\Backend\Routing\UriBuilder;
   use TYPO3\CMS\Core\Attribute\AsEventListener;

   #[AsEventListener(identifier: 'my-ext/extend-a11y-scan')]
   final class ExtendA11yScan
   {
       public function __construct(
           private readonly UriBuilder $uriBuilder,
       ) {}

       public function __invoke(ModifyScanSettingsEvent $event): void
       {
           if ($event->getPageUid() === 0) {
               return;
           }

           $event->addIssueProvider(
               'my-ext',
               (string)$this->uriBuilder->buildUriFromRoute(
                   'ajax_my_ext_a11y_issues',
                   ['pageUid' => $event->getPageUid()],
               ),
           );

           $event->addClassificationRule(
               'my-ext/record-title-missing',
               'editor',
               'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a11y.hint.recordTitleMissing',
               'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a11y.hint.recordTitleMissing.developer',
           );

           $event->replaceRule('a11y-img-alt-too-short', 'my-ext');
       }
   }

The route has to be registered with the key ``my_ext_a11y_issues`` in
``Configuration/Backend/AjaxRoutes.php`` of the extension. TYPO3 prefixes the
keys of this file with ``ajax_``, so the route is addressed as
``ajax_my_ext_a11y_issues`` with the ``UriBuilder``. Its target has to return
the JSON described in :ref:`extending-the-scan-providers`.

.. _extending-the-scan-browser-event:

Browser event
===============

After every successful scan the browser dispatches the
``a11y-by-default:scan-finished`` event on ``document``, in the
Accessibility module and in the summary above the page module. The event is
a ``CustomEvent`` with these ``detail`` properties:

``pageUid``
    The scanned page.

``language``
    Only in the language comparison view of the page module, where every
    language column is scanned on its own: the language of the column. The
    property is missing everywhere else.

``result``
    The scan result with the arrays ``violations``, ``incomplete`` and
    ``passes``, the scanned ``url`` and ``failedProviders`` (the identifiers
    of the failed providers). Replaced rules and provider issues are already
    applied. In the summary the result is the complete one, not reduced to the
    findings the current backend user may see.

``editorFindings``
    Only in the summary of the page module: the findings of ``violations``
    the classification gives the editor, whatever the access of the current
    backend user. Every entry has the properties ``issue`` (the finding) and
    ``classification`` with ``responsibility``, ``hint`` and, where the finding
    belongs to a content element, ``contentElementUid`` and ``record``. The
    list **Findings for editors** of the summary is built from it.

.. code-block:: javascript

   document.addEventListener('a11y-by-default:scan-finished', (event) => {
     const { pageUid, result } = event.detail;
     console.info(
       `Page ${pageUid}: ${result.violations.length} violations`,
       result.failedProviders,
     );
   });

The event is not dispatched if the scan fails.

.. _extending-the-scan-summary:

Adding to the page summary
============================

The summary above the page module is the Fluid template
``EXT:a11y_by_default/Resources/Private/Templates/PageLayout/Summary.html``,
the summaries of the language comparison view are
``PageLayout/ColumnSummaries.html``. Both render the partial
``PageLayout/SummaryBlock.html`` per summary.
It has a place named ``pageLayoutSummary`` where other extensions add
partials, for example a list of their own findings. The summary then shows a
button that expands these partials below its counts; it starts collapsed.

The place is marked with the
:php:`FGTCLB\A11yByDefault\ViewHelpers\InjectVariablesViewHelper`, which
dispatches the PSR-14 event
:php:`FGTCLB\A11yByDefault\Event\ViewHelpers\ModifyInjectVariablesViewHelperEvent`.
Both are built like their counterparts in ``web-vision/deepl-base``, but they
are classes of their own: a listener to the event of ``web-vision/deepl-base``
does not receive this one. The event has these methods:

``getIdentifier(): string``
    The name of the place, ``pageLayoutSummary`` for the summary.

``getLocalVariableProvider(): VariableProviderInterface``
    Variables only for the content of the place. They are gone after it.

``getGlobalVariableProvider(): VariableProviderInterface``
    Variables of the whole template. Variables added here stay available
    after the place as well.

The ViewHelper throws an
:php:`FGTCLB\A11yByDefault\Exception\InvalidInjectionPlaceException`
(code ``1797189210``) if its ``identifier`` is empty.

A listener adds partial names to the local variable ``summaryPartials``, and
any variables the partials need:

.. code-block:: php
   :caption: EXT:my_ext/Classes/EventListener/AddA11ySummaryList.php

   <?php

   declare(strict_types=1);

   namespace MyVendor\MyExt\EventListener;

   use FGTCLB\A11yByDefault\Event\ViewHelpers\ModifyInjectVariablesViewHelperEvent;
   use TYPO3\CMS\Core\Attribute\AsEventListener;

   #[AsEventListener(identifier: 'my-ext/add-a11y-summary-list')]
   final class AddA11ySummaryList
   {
       public function __invoke(ModifyInjectVariablesViewHelperEvent $event): void
       {
           if ($event->getIdentifier() !== 'pageLayoutSummary') {
               return;
           }
           $local = $event->getLocalVariableProvider();
           $partials = $local->get('summaryPartials');
           $local->add('summaryPartials', [...(is_array($partials) ? $partials : []), 'MyExt/SummaryList']);
           $local->add('myExtList', ['title' => 'My findings']);
       }
   }

The partial gets all variables of the summary, among them ``summary.pageUid``.

In the language comparison view the page module has one summary per language
column, and the place is rendered once in each. These variables keep a partial
correct there:

``summary.language``
    The language of the column, an empty string in the summary above the
    page. Put it into the markup next to the page, so the script of the list
    knows which scan result belongs to it.

``summary.detailsId``
    The id of the details the partial is rendered into. It is unique per
    summary and a good prefix for ids of the partial.

``summary.headingLevel`` and ``summary.subHeadingLevel``
    The level of the heading of a list and of the headings below it, ``2``
    and ``3`` above the page. In a column they follow the heading TYPO3 puts
    into the header of the column, which differs between TYPO3 13.4 and 14.3.

A summary is moved into the header of its column in the browser, which is
inside the form of the page module. A partial must therefore not contain a
form of its own, and its buttons need ``type="button"``.

The summary is rendered with the backend view factory, so the partial path is
added through page TSconfig like any other backend template override:

.. code-block:: typoscript
   :caption: EXT:my_ext/Configuration/page.tsconfig

   templates.fgtclb/a11y-by-default.1797300000 = my-vendor/my-ext:Resources/Private/A11ySummary

The partial then lives in
``EXT:my_ext/Resources/Private/A11ySummary/Partials/MyExt/SummaryList.html``.
Use a folder named after the extension, so partials of several extensions do
not collide.

.. _extending-the-scan-summary-counts:

Counting what the list shows
------------------------------

Without injected lists the summary counts the scan result. With a list, its
counts would not match what the list shows, for example when the list leaves
out developer findings or other languages. The list therefore reports its
numbers, and the summary shows those instead:

.. code-block:: javascript

   document.dispatchEvent(new CustomEvent('a11y-by-default:summary-counts', {
     detail: {
       pageUid: 42,
       source: 'my-ext',
       counts: { critical: 0, serious: 1, moderate: 3, minor: 0 },
       needsReview: 1,
     },
   }));

``pageUid``
    The page of the summary. Reports for other pages are ignored.

``language``
    The language of the summary the list is in (``summary.language``), in the
    language comparison view of the page module. Leave it out for the summary
    above the page. A report that names no language is ignored by the
    summaries of the columns, which then keep their own count.

``source``
    A name for the list. The summary shows the sum of all lists; a list that
    reports again replaces its own numbers. Each list reports only the
    findings it shows itself: the summary cannot tell whether two lists show
    the same finding, so a finding reported by both is counted twice.

``counts``
    Required. Findings per impact, as the list shows them. The keys are
    ``critical``, ``serious``, ``moderate`` and ``minor``; an impact left out
    counts as 0. Send an empty object if the list shows no findings.

``needsReview``
    Required. Findings the list marks for manual review, ``0`` if there are
    none.

Every number is a non-negative integer. A report without ``counts`` or
``needsReview``, with an unknown impact or with another value is ignored, and
the summary keeps the numbers it had.

Until the first list reports, the summary shows its own count of the scan
result. A list reports again whenever its content changes, for example after
the scan has finished.

