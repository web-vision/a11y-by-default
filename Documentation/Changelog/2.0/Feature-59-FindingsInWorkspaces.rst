.. _feature-59:

=====================================
Feature: #59 - Findings in workspaces
=====================================

Description
===========

The Accessibility module was available in the live workspace only. As every
other part of the extension is bound to the permission of that module, a
backend user who worked in a workspace saw no module, no summary above the
**Page** module, no findings in the edit forms and no button for the AI alt
text.

The new feature switch :confval:`features.workspaces <confval-features-workspaces>`
makes the module available in every workspace. All parts of the extension
then check the content of the workspace the backend user works in:

*   The rendered page that is scanned is the workspace version of the page as
    the backend user sees it in the frontend. The preview link of a workspace
    opens a comparison of the live and the workspace version; that comparison
    is not scanned, because it would report the findings of both. A page the
    core offers no preview for in the workspace, such as a folder or a page
    deleted in the workspace, is not scanned, as in the live workspace. A page
    with access restrictions is scanned as a member of the frontend user
    groups its live and its workspace version require. The badge the core
    shows in the corner of a preview is not part of the page and is not
    checked. The scan compares the page with the workspace versions of its
    content elements and images: an image marked decorative or an alternative
    text changed in the workspace counts with its new value.
*   The image data findings come from the workspace versions. A content
    element or image that exists in the workspace only is checked, one that
    the workspace deletes or moves away is not. An alternative text changed in
    the workspace counts with its new value.
*   The published content is not checked while a workspace is selected. Switch
    to the live workspace to check it.

Impact
======

The switch is off by default, so the extension stays in the live workspace
until an administrator switches it on and clears all caches. With the switch,
backend users with the permission for the module **Accessibility** see the
module and its findings in their workspaces, and may request AI alt texts
there. The permission itself is unchanged.

The command :bash:`a11y-by-default:generate-alt-text` still works on the live
workspace only.

.. index:: Backend, ext:a11y_by_default
