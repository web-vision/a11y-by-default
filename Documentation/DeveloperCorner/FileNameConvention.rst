.. _file-name-convention:

========================
File name convention
========================

The extension can tell editors that the name of an image file says nothing
about the image, for example ``IMG_4711.jpg``. The convention is fixed in
code and can be adjusted by an integrator with a PSR-14 event.

.. _file-name-convention-switch:

The switch
==========

Everything described here is behind the switch ``features.fileNameCheck`` of
the extension configuration (see :ref:`extension-configuration-settings`), off
by default. It governs two things:

*   the image check ``file-name-convention``, which reports the file in the
    image list of the Accessibility module, in the page module and in the
    reference form;
*   the warning shown after an upload in the file list and after a rename in
    the backend.

The alternative text check ``suspicious-alt-text`` also uses the convention to
recognise an alternative text that looks like a camera file name. That is a
judgement about the alternative text, not about the file, so it is always
active and does not depend on the switch.

.. _file-name-convention-patterns:

The patterns
============

Only image files are judged, and only the name without its extension.

``camera``
    A name given by a camera, such as ``IMG_4711``, ``DSC01234`` or
    ``20240512_143022``.

``numeric``
    Digits only, such as ``123456``.

``date``
    A date only, such as ``2024-05-12``, ``2024_05_12`` or ``12.05.2024``.
    Impossible dates are not dates.

``hash``
    Eight or more hexadecimal digits and dashes, such as a checksum.

``generic``
    A generic word such as ``bild``, ``image``, ``banner`` or ``thumbnail``,
    alone or followed by a running number as operating systems append it to a
    duplicate: ``bild-1``, ``image_02``, ``foto (3)``. A finding for such a
    name carries the number as ``counter`` in its details. A word inside a
    descriptive name (``bild-vom-sommerfest``) is fine.

The first pattern that matches wins, in the order above.

.. _file-name-convention-event:

Adjusting the convention
========================

:php:`FGTCLB\A11yByDefault\Event\BeforeFileNameConventionConfigurationEvent`
is dispatched once per request, when the convention is first needed. The
event offers:

``getGenericWords()``, ``addGenericWords()``, ``setGenericWords()``
    The generic words, lower case. Add words, or replace the list.

``getGenericExpressions()``, ``addGenericExpression()``, ``setGenericExpressions()``
    Regular expressions with delimiters. A name that they find, without its
    extension, counts as ``generic``. Anchor them yourself.

``getDisabledPatterns()``, ``disablePattern()``, ``enablePattern()``
    Switch one of the five patterns off or on again, with a
    :php:`FileNameConventionPattern` case.

.. code-block:: php

   namespace MyVendor\MyExtension\EventListener;

   use FGTCLB\A11yByDefault\Event\BeforeFileNameConventionConfigurationEvent;
   use FGTCLB\A11yByDefault\FileName\FileNameConventionPattern;
   use TYPO3\CMS\Core\Attribute\AsEventListener;

   #[AsEventListener('my-extension/file-name-convention')]
   final class FileNameConventionListener
   {
       public function __invoke(BeforeFileNameConventionConfigurationEvent $event): void
       {
           $event->addGenericWords(['teaser', 'pressefoto']);
           $event->addGenericExpression('/^export[-_ ]/i');
           $event->disablePattern(FileNameConventionPattern::HASH);
       }
   }

The adjusted convention applies to the image check, to the upload and rename
warnings and to the camera heuristic of the alternative text check alike.
