.. _upgrade:

=======
Upgrade
=======

.. _upgrade-1-to-2:

Upgrade from 1.x to 2.0
=======================

Version 2.0 changes the vendor from :php:`WebVision` to :php:`FGTCLB`. This
is a clean break: the old names are not kept as aliases. The extension key
``a11y_by_default`` stays, and with it every :file:`EXT:a11y_by_default/...`
path, label reference, route and backend module identifier. The changelog
entry is :ref:`breaking-38`.

What changes for a site
-----------------------

Require the new package and remove the old one:

..  code-block:: bash
    :caption: Switch the package

    composer remove web-vision/a11y-by-default
    composer require fgtclb/a11y-by-default

The old package ``web-vision/a11y-by-default`` is abandoned. Version 1.x
receives no further releases and no security fixes, and is not supported any
longer. Version 2.x is supported until 2029-06-30.

The new package declares a Composer conflict with the old one. If another
extension still requires ``web-vision/a11y-by-default``, Composer refuses to
install ``fgtclb/a11y-by-default`` and the ``composer remove`` above fails.
Such extensions have to switch their requirement to
``fgtclb/a11y-by-default:^2``.

What changes for integrators and developers
-------------------------------------------

Event listeners
    Listeners for
    :php:`ModifyScanSettingsEvent` and
    :php:`ModifyInjectVariablesViewHelperEvent` have to import the new
    namespace. Class aliases do not help here, because the core finds
    listeners by the exact class name of the event.

    ..  code-block:: diff
        :caption: Listener imports

        -use WebVision\A11yByDefault\Event\ModifyScanSettingsEvent;
        +use FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent;
        -use WebVision\A11yByDefault\Event\ViewHelpers\ModifyInjectVariablesViewHelperEvent;
        +use FGTCLB\A11yByDefault\Event\ViewHelpers\ModifyInjectVariablesViewHelperEvent;

    The same applies to every other class of the extension you use, for
    example :php:`InvalidScanSettingException` or
    :php:`InvalidInjectionPlaceException`.

    A listener typed against the old ``WebVision\...`` class is still
    registered without an error, but it is never called: custom rules and
    summary partials silently disappear. Find leftovers with:

    ..  code-block:: bash
        :caption: Search for the old names

        grep -rnE 'WebVision[\\/]A11yByDefault|web-vision/a11y-by-default' .

    The search also finds the old ViewHelper namespace, TSconfig key and
    JavaScript module prefix described below.

Overridden summary templates
    A template that overrides :file:`Summary.html` or uses the ViewHelpers of
    the extension needs the new ViewHelper namespace:

    ..  code-block:: diff
        :caption: ViewHelper namespace

        -xmlns:a11y="http://typo3.org/ns/WebVision/A11yByDefault/ViewHelpers"
        +xmlns:a11y="http://typo3.org/ns/FGTCLB/A11yByDefault/ViewHelpers"

    The inline form changes the same way:

    ..  code-block:: diff
        :caption: Inline ViewHelper namespace

        -{namespace a11y=WebVision\A11yByDefault\ViewHelpers}
        +{namespace a11y=FGTCLB\A11yByDefault\ViewHelpers}

Page TSconfig template overrides
    The key of the backend template override follows the Composer package
    name:

    ..  code-block:: diff
        :caption: Page TSconfig

        -templates.web-vision/a11y-by-default.1797300000 = my-vendor/my-ext:Resources/Private/A11ySummary
        +templates.fgtclb/a11y-by-default.1797300000 = my-vendor/my-ext:Resources/Private/A11ySummary

JavaScript imports
    The import prefix of the JavaScript modules changes:

    ..  code-block:: diff
        :caption: JavaScript module prefix

        -import '@web-vision/a11y-by-default/a11y-module.js';
        +import '@fgtclb/a11y-by-default/a11y-module.js';

    PHP code calling :php:`loadJavaScriptModule()` with the old prefix has to
    be changed the same way.

Extensions with their own Services.yaml
    Registrations that name classes of the extension, such as listener tags
    with a ``method`` or decorators, need the new namespace.

Classification rules for axe-core rules
    Every rule axe-core runs by default has a classification of the extension
    now, see :ref:`breaking-69`. The rules of the extension cannot be
    overridden, so a call of :php:`addClassificationRule()` with the id of an
    axe-core rule has no effect any more. Remove it. Rules of your own issue
    providers are not affected.
