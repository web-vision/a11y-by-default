.. _feature-63:

===========================================================
Feature: #63 - Findings per language in the comparison view
===========================================================

Description
===========

In the language comparison view of the **Page** module every language column
has a summary of its own. It is shown in the header of the column. The one
summary above the page, which mixed the findings of all languages shown, is
gone in this view. The **Columns** view keeps its one summary above the page.

*   A summary covers the language of its column: the rendered page is scanned
    in that language, and the image data findings are those of that language
    and of content in "all languages". Counts, badges, the list, the button
    **Check again** and the status announcements belong to the column.
*   The pages of the columns are scanned one after the other.
*   A column of a language the backend user may not access gets no summary.
    Neither a preview URL, nor findings, nor content facts, nor a count of that
    language are sent to the browser. TYPO3 13.4 draws the column of the
    default language also without access to it, TYPO3 14.3 also the column of
    a translation that is requested by its uid.
*   Findings in languages that have no column and that the backend user may
    access are counted on the server. One line above the columns shows the
    number, for example "2 more findings in other languages", and only when
    there are such findings.
*   A summary whose column is not found in the page, for example because
    another extension draws the view differently, stays above the page and
    names its language in a heading.

See :ref:`users-manual-image-findings-comparison-view`.

Impact
======

The summaries are rendered above the page and moved into the header cell of
their column (:html:`.t3-page-column-lang-name[data-language-uid]`) in the
browser. A summary is the element with the attribute
:html:`data-a11y-page-summary`; in a column it has the attribute
:html:`data-language` and the id :html:`a11y-page-summary-app-l<language>`.
The summary of the **Columns** view keeps the id
:html:`a11y-page-summary-app`.

For extensions that extend the scan or the summary
(:ref:`extending-the-scan`):

*   :php:`FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent` is dispatched
    once per summary. The new methods :php:`getLanguage()` and
    :php:`getLanguagesInView()` return the language of the column and the
    languages of all columns.
*   The browser events :js:`a11y-by-default:scan-finished`,
    :js:`a11y-by-default:scan-failed`, :js:`a11y-by-default:summary-counts`
    and :js:`a11y-by-default:recheck-provider` carry the property
    :js:`language` when they belong to the summary of a column. A list that
    reports its counts for a column has to send it.
*   Partials added to the place :php:`pageLayoutSummary` are rendered once per
    summary. The variables :html:`{summary.language}`,
    :html:`{summary.detailsId}`, :html:`{summary.headingLevel}` and
    :html:`{summary.subHeadingLevel}` keep ids unique and headings in order.
*   The route :php:`ajax_a11y_by_default_page_issues` accepts the parameter
    :php:`shown` (a comma separated list of language uids) next to
    :php:`languages`: the languages of all columns. Findings in them are not
    counted as findings in other languages.
*   :php:`FGTCLB\A11yByDefault\Backend\PageModuleLanguagesInterface` has the
    new methods :php:`comparisonColumns()` and
    :php:`comparisonColumnHeadingLevel()`.

.. index:: Backend, Fluid, JavaScript, PHP-API, ext:a11y_by_default
