.. _users-manual-image-findings-page-module:

=================================
Image findings in the page module
=================================

The summary above the **Page** module checks the alternative texts of the
images on the page and lists what needs attention. The list is only visible to
backend users who may open the **Accessibility** module
(:ref:`users-manual-access`).

#.  Open the **Page** module and select a page. The summary shows the number of
    findings per severity once the scan has finished.
#.  Select **Show findings** to open the details. The part **Image data** lists
    the findings per content element, the most severe first.
#.  Select the edit button of a finding to open the image. The button is only
    there where you may edit the record.

The language of the page module
===============================

The summary follows the language the **Page** module shows.

*   In the **Columns** view with a language selected, the findings, the counts,
    the notices at the content elements and **Check again** cover that
    language. Content in "all languages" is shown in every view and is always
    included. The rendered page that is scanned is the page in that language.
    Where it shows content elements of the default language that have no
    visible translation, their findings are listed too, with the note "Comes
    from the default language record, no visible translation exists. Fix it
    there."
*   In the **Language comparison** view the findings of every language that the
    view shows are listed. When they are in more than one language, each
    finding names its language. Only one rendered
    page is scanned: the one in the first language shown that you may access,
    which is the default language when it is among them. The findings of the
    image data cover all languages shown.
*   Findings in other languages that you may access are not hidden silently.
    The footer of the list says how many there are, for example "2 more
    findings in other languages". Only the number is known to the summary, the
    texts of those findings stay on the server. Switch the language of the page
    module to see them. Languages you may not access are neither listed nor
    counted. Where you may access none of the languages the page module shows,
    the summary is not shown.

The module **Accessibility** has a language selection of its own, see
:ref:`users-manual-language`. It scans the rendered page in the language you
select and lists the image data findings of that language. The link of the
summary opens it in the language the summary scanned.

Findings at the content element
===============================

A content element with findings shows a yellow notice below its preview, for
example "1 accessibility finding", with a badge per severity. Select the
notice to open the list of the findings of this element, with the same edit
buttons as in the summary. Select it again to close the list.

Findings that belong to no content element on the page are only listed in
the summary. Only users who may open the **Accessibility** module see the
notices. They appear when the scan has finished and are updated by
**Check again**.

Check again
===========

Below the list the button **Check again** fetches the image data of the page
again, for example after you have edited an alternative text in another tab.
The list, the counts and the colour of the summary are updated. The button
does not check the rendered page: that happens when you reload the page module.
It does not start an analysis of the text contrast and does not call an AI
service, it only reads what the checks know already.

While the check runs, the button is greyed out and reads **Checking…**; it keeps
the keyboard focus. When it has finished, a screen reader announces the result,
for example the number of image findings.

Reading the findings
====================

Every finding names its severity as text and with an icon. The count in the
summary includes the image findings. Images marked as
:ref:`decorative <users-manual-decorative-images>` are not checked and do not
count.

The list never says that everything is fine when it cannot know:

*   If the image data could not be fetched, the list says so and the summary is
    not green.
*   If a check could not run, the list shows a note and the finding that
    needs review stays in the count.
*   If the scan fails, the list says that the findings are not available.
    Reload the page to try again.

When the list opens, a screen reader hears the number of image findings in the
status of the summary.
