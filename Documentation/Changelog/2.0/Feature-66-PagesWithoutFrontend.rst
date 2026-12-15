.. _feature-66:

=================================================================
Feature: #66 - Pages without content of their own are not checked
=================================================================

Description
===========

A folder, a spacer, a shortcut, a link or a mount point that shows another
page has no content of its own to check. The summary above the **Page**
module and the **Accessibility** module used to scan such a page anyway and
reported an error or the findings of another page.

These pages are no longer scanned:

*   **Pages without frontend:** every page the core offers no preview for,
    such as a folder or a spacer, a page deleted in the workspace, and a page
    of a page type the installation does not know, such as a former recycler.
    In a workspace the workspace version of the page decides.
*   **Shortcuts:** the module links to the page the shortcut leads to, found
    as the frontend finds it: the selected page, or the first subpage or the
    parent page of the selected page or of the shortcut, without hidden
    pages, folders and spacers, following a shortcut to another shortcut. A shortcut to a random subpage (TYPO3 13
    only, TYPO3 14 leads to the first subpage instead) or one whose target
    cannot be found is named without a link.
*   **Mount points** that show the content of the mounted page: the module
    links to the mounted page. A mount point that shows its own content is
    checked as before.
*   **Links:** the module says what the page links to: a file, an e-mail
    address, an external address or a telephone number, or it links to the
    linked page.

In the **Page** module these pages get no summary, no notices at the content
elements and no scan. The page module of the core already says where the
content of a shortcut or a link is. A mount point and a page without frontend
get one line instead, the notice of the **Accessibility** module.

The **Accessibility** module shows nothing of a page the backend user may not
see, and a page it links to only when the user may see that page.

In the **Accessibility** module these pages show a notice instead of the
engine choice, the scan button, the tabs and the language selection. The link
to another page opens the module for that page in the same language. A page
for which no address can be built, for example because it belongs to no site,
is still scanned and reports that no preview is available.

The module without a selected page shows its notice the same way: the module
title and the notice, without the note on automated checks.

Impact
======

No configuration is needed. Whether a page has a frontend follows the
decision of the core for the **View** button, including
:typoscript:`TCEMAIN.preview.disableButtonForDokType`.

.. index:: Backend, ext:a11y_by_default
