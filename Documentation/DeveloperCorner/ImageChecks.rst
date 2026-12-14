.. _image-checks:

============
Image checks
============

The image checks judge the stored data of the images on a page, not the
rendered HTML: the alternative text and the title of every image reference of
the content elements of the page, in every language, including hidden and
scheduled records and the images of inline child records such as carousel
items. The checks are always active, there is no switch for them. Their
results are only delivered to backend users who may open the Accessibility
module.

Images an editor marked as decorative are left out of every check.

.. _image-checks-rules:

Built-in checks
===============

``missing-alt-text``
    Error. The effective alternative text is empty.

``suspicious-alt-text``
    Warning. An alternative text is present but says nothing: it looks like a
    file name (an image file extension, the name of the file, or a camera file
    name such as ``IMG_4711``), consists only of a generic word such as
    "image", starts with a redundant introduction such as "image of", or is
    shorter than the minimum length (``suspiciousAltTextMinLength`` in the
    extension configuration, default 5). Every pattern that hits is reported.

``redundant-alt-title``
    Warning. Alternative text and title are identical.

The camera file name heuristic of ``suspicious-alt-text`` is always active.
The feature switch ``features.fileNameCheck`` does not affect it.

.. _image-checks-registry:

Adding a check
==============

Every service that implements
:php:`FGTCLB\A11yByDefault\ImageCheck\CheckInterface` is collected by the
:php:`FGTCLB\A11yByDefault\ImageCheck\CheckRegistry`. The interface is
autoconfigured with the tag ``a11y_by_default.image_check``, so with
autoconfiguration enabled in the ``Services.yaml`` of the extension, no
further registration is needed:

.. code-block:: php

   <?php

   declare(strict_types=1);

   namespace MyVendor\MyExtension\ImageCheck;

   use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
   use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
   use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
   use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
   use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;

   final class TinyImageCheck implements CheckInterface
   {
       public function getIdentifier(): string
       {
           return 'my-tiny-image';
       }

       public function getScope(): CheckScope
       {
           return CheckScope::FILE;
       }

       public function isEnabled(): bool
       {
           return true;
       }

       public function check(CheckSubjectInterface $subject): CheckResult
       {
           $tooSmall = $subject->getFile()->getProperty('width') < 100;

           return new CheckResult(
               $this->getIdentifier(),
               $subject->getFileUid(),
               $subject->getFileReferenceUid(),
               CheckScope::FILE,
               $tooSmall ? CheckSeverity::WARNING : CheckSeverity::OK,
               'Image is very small.',
           );
       }
   }

If the service definitions of the extension do not use autoconfiguration, add
the tag ``a11y_by_default.image_check`` to the service.

``getIdentifier()``
    A stable identifier. It is the suffix of the rule id ``image-check/<identifier>``
    in the JSON route and of the label keys ``finding.<identifier>`` and
    ``issue.help.<identifier>`` in
    ``EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf``.
    A check without these labels is shown with a generic text. A check of
    another extension brings its own labels, see below.

``getScope()``
    :php:`CheckScope::REFERENCE` for a rule that judges one use of an image
    (the subject is a :php:`FileReferenceSubject`, which also offers the
    effective alternative text and title), :php:`CheckScope::FILE` for a rule
    that judges the file itself (the subject is a :php:`FileSubject`). A file
    finding is reported once per file and rule and shown at every use of the
    file.

``isEnabled()``
    Whether the check takes part. The registry only hands out enabled checks.
    A check behind a switch of the extension configuration returns the
    effective state of that switch, for example
    :php:`FeatureToggles::fileNameCheckEnabled()`.

``check()``
    Returns a :php:`CheckResult`. Severity ``OK`` means no finding, ``ERROR``
    is shown as serious, ``WARNING`` as moderate and ``INFO`` as minor. The
    message of the result is a fixed English text for logs; editors see the
    translated label of the identifier.

A check that throws does not stop the others: the exception is logged, and
the result of the page is marked as incomplete, so the page never appears
clean because a check failed.

Labels of a check of another extension
--------------------------------------

A check implements the optional interface
:php:`FGTCLB\A11yByDefault\ImageCheck\LabelReferenceProviderInterface` to ship
its own labels. The method ``getLabelReferencePrefix()`` returns the prefix of
the label references of the check, including the trailing colon. The key is
appended and the result is handed unchanged to
:php:`TYPO3\CMS\Core\Localization\LanguageService::sL()`. Two forms work:

.. code-block:: php

   final class TinyImageCheck implements CheckInterface, LabelReferenceProviderInterface
   {
       // ... see above

       public function getLabelReferencePrefix(): string
       {
           // File reference, all supported TYPO3 versions
           return 'LLL:EXT:my_extension/Resources/Private/Language/locallang_imagecheck.xlf:';

           // Translation domain, TYPO3 14 only: the file
           // EXT:my_extension/Resources/Private/Language/imagecheck.xlf
           return 'my_extension.imagecheck:';
       }
   }

The translation domain form (``<extension key>.<domain>:``) is available since
TYPO3 14.0 and is not resolved on TYPO3 13. A check that has to run on both
versions uses the ``LLL:EXT:`` form.

The resource contains the keys ``finding.my-tiny-image`` (the text of a
finding) and ``issue.help.my-tiny-image`` (the help text of the rule). Both are
looked up there first. A key that does not resolve there is taken from
``EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf``,
which finally leads to the generic texts. Without the interface, the labels
of the check can only be added by overriding that file through
``$GLOBALS['TYPO3_CONF_VARS']['SYS']['locallangXMLOverride']``.

.. _image-checks-event:

Word lists of the alternative text check
========================================

The generic words and the redundant introductions of ``suspicious-alt-text``
are built in for German and English. Generic words are matched in the
language of the record; German is the default for languages without a list.
Redundant introductions of every list are matched in all languages, because
a German page may still carry "Photo: ...". The PSR-14 event
:php:`FGTCLB\A11yByDefault\Event\BeforeSuspiciousAltTextConfigurationEvent`
lets a site package add lists for further languages:

``getGenericWords(): array`` and ``getRedundantPrefixes(): array``
    The lists as ``language code => list of lower-case entries``. The keys
    are ISO 639-1 codes of the site languages plus ``default``.

``addGenericWords(string $languageIsoCode, array $words): void``
    Adds generic words for a language. Entries are trimmed, lower-cased and
    deduplicated.

``addRedundantPrefixes(string $languageIsoCode, array $prefixes): void``
    Adds redundant introductions for a language. An introduction only counts
    as a whole word: "abbildung" does not hit "Abbildungsverzeichnis".
    An introduction that ends in punctuation, such as ``grafik:``, carries
    its own boundary.

.. code-block:: php

   <?php

   declare(strict_types=1);

   namespace MyVendor\MyExtension\EventListener;

   use FGTCLB\A11yByDefault\Event\BeforeSuspiciousAltTextConfigurationEvent;
   use TYPO3\CMS\Core\Attribute\AsEventListener;

   #[AsEventListener('my-extension/french-alt-text-lists')]
   final class FrenchAltTextLists
   {
       public function __invoke(BeforeSuspiciousAltTextConfigurationEvent $event): void
       {
           $event->addGenericWords('fr', ['photo', 'image', 'logo', 'icône']);
           $event->addRedundantPrefixes('fr', ['image de', 'photo de']);
       }
   }

.. _image-checks-route:

JSON route
==========

The findings of a page are delivered by the backend AJAX route
``a11y_by_default_page_issues`` (path ``/a11y-by-default/page-issues``, method
``GET``). Build its URL with the backend ``UriBuilder``, which prefixes the
route name with ``ajax_``:

.. code-block:: php

   $uri = (string)$uriBuilder->buildUriFromRoute(
       'ajax_a11y_by_default_page_issues',
       ['id' => $pageUid],
   );

Parameters
----------

``id`` (required)
    The page. A missing, zero, negative or non-numeric value answers ``400``
    with ``{"error":"missing-page-id"}``.

``element`` (optional)
    The uid of a content element. Only the images of this element and its
    inline child records are checked. A value that is no positive integer
    answers ``400`` with ``{"error":"invalid-element"}`` instead of falling
    back to the whole page.

``languages`` (optional)
    Comma separated ``sys_language_uid`` values, for example ``0,1``. The list
    is limited to these languages; records in "all languages" (``-1``) always
    stay. Entries that are no uid are dropped, and a value without any valid
    entry does not limit the list. Findings of languages the backend user may
    not edit are never part of the answer, whatever the parameter says.

Access
------

The route answers ``403`` with ``{"error":"forbidden"}`` in each of these
cases:

*   the backend user may not open the Accessibility module (module permission
    of the user or a group, and the workspace restriction of the module);
*   the user may not read the page, or the page does not exist.

Every other case answers ``200``.

Response
--------

A JSON array of issues in the structure of the scanning engines (see
:ref:`extending-the-scan-providers`). An empty array means: no findings.
There is one issue per finding, with the rule id ``image-check/<identifier>``
and the impact ``serious``, ``moderate`` or ``minor`` for the severities
``ERROR``, ``WARNING`` and ``INFO``. Each node carries the record that holds
the image and an ``imageCheck`` object with what a list needs to show the
finding:

.. code-block:: json

   [
     {
       "id": "image-check/missing-alt-text",
       "impact": "serious",
       "description": "Alt text is missing",
       "help": "Image needs an alternative text or must be marked decorative",
       "helpUrl": "https://www.w3.org/WAI/tutorials/images/",
       "tags": ["image-check"],
       "nodes": [
         {
           "html": "<img src=\"team.jpg\" alt=\"\">",
           "target": [],
           "contentElementUid": 42,
           "dataAvailable": false,
           "record": { "table": "tt_content", "uid": 42 },
           "imageCheck": {
             "contentElement": "Team",
             "item": "",
             "contentType": "Text and Images",
             "fileName": "team.jpg",
             "message": "Alt text is missing",
             "languageUid": 0,
             "language": "English",
             "languageFlag": "us",
             "hidden": false,
             "editable": true,
             "referenceUid": 7
           }
         }
       ]
     }
   ]

``record``
    The record that holds the image reference: the content element itself or
    an inline child record such as a carousel item.

``imageCheck.item``
    The title of the inline child record, empty for an image of the content
    element itself.

``imageCheck.editable``
    Whether the backend user may edit the record. Without it, no edit button
    should be offered.

``imageCheck.referenceUid``
    The uid of the file reference, to open the image in the edit form of the
    content element.

If a check threw, one more issue with the id ``image-check/incomplete`` and
without nodes is part of the array.
