<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Service;

use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Resource\Exception\ResourceDoesNotExistException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ProcessedFileRepository;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Schema\Field\FieldTypeInterface;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Builds per-content-element "ground truth" facts from the database (tt_content, FAL), so accessibility
 * findings can be correlated against real editable content instead of relying on template markup conventions.
 *
 * The facts cover the content elements the rendered page of one language shows in the workspace of the context,
 * see {@see PageContentRecords}.
 */
final class ContentFactsService
{
    private const RENDERED_HEADER_LAYOUTS = [1, 2, 3, 4, 5, 6];
    private const HIDDEN_HEADER_LAYOUT = 100;
    /** The internal note of a content element, which the frontend does not render. */
    private const INTERNAL_NOTE_FIELD = 'rowDescription';

    public function __construct(
        private readonly PageContentRecords $pageContentRecords,
        private readonly ResourceFactory $resourceFactory,
        private readonly ProcessedFileRepository $processedFileRepository,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * @return array<int, array{headings: list<array{text: string, level: int|null}>, links: list<array{text: string, href: string}>, images: list<array{hasAltData: bool, alternative: string, title: string, fileName: string, matchers: list<string>, isDecorative: bool}>, tables: list<array{cellTexts: list<string>}>, markup: list<string>, rawMarkup: bool}>
     */
    public function getContentFacts(int $pageUid, int $language): array
    {
        $contentRows = $this->pageContentRecords->contentElementsOf($pageUid, $language);
        $contentUids = array_map(static fn(array $row): int => (int)$row['uid'], $contentRows);
        $imagesByUid = $this->getImageFactsGroupedByContentElement($contentUids);

        $facts = [];
        foreach ($contentRows as $row) {
            $uid = (int)$row['uid'];
            $facts[$uid] = [
                'headings' => $this->buildHeadingFacts($row),
                'links' => $this->buildLinkFacts($row),
                'images' => $imagesByUid[$uid] ?? [],
                'tables' => $this->buildTableFacts((string)$row['bodytext']),
                'markup' => $this->buildMarkupFacts($row),
                // The element "Plain HTML" outputs its markup without the processing of the rich text editor.
                'rawMarkup' => $row['CType'] === 'html',
            ];
        }

        return $facts;
    }

    /**
     * @param array<string, mixed> $row a tt_content row
     * @return list<array{text: string, level: int|null}>
     */
    private function buildHeadingFacts(array $row): array
    {
        $headings = [];
        $headerText = trim((string)$row['header']);
        $headerLayout = (int)$row['header_layout'];

        if ($headerText !== '' && $headerLayout !== self::HIDDEN_HEADER_LAYOUT) {
            $level = in_array($headerLayout, self::RENDERED_HEADER_LAYOUTS, true) ? $headerLayout : null;
            $headings[] = ['text' => $headerText, 'level' => $level];
        }

        return [...$headings, ...$this->extractBodytextHeadings((string)$row['bodytext'])];
    }

    /**
     * @return list<array{text: string, level: int|null}>
     */
    private function extractBodytextHeadings(string $bodytext): array
    {
        $xpath = $this->createXPath($bodytext);
        $headings = [];
        foreach ($xpath->query('//h1 | //h2 | //h3 | //h4 | //h5 | //h6') ?: [] as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            $text = trim($node->textContent);
            if ($text !== '') {
                $headings[] = ['text' => $text, 'level' => (int)substr($node->nodeName, 1)];
            }
        }

        return $headings;
    }

    /**
     * @param array<string, mixed> $row a tt_content row
     * @return list<array{text: string, href: string}>
     */
    private function buildLinkFacts(array $row): array
    {
        $headerText = trim((string)$row['header']);
        $headerLink = trim((string)$row['header_link']);
        $links = $headerText !== '' && $headerLink !== '' ? [['text' => $headerText, 'href' => $headerLink]] : [];

        return [...$links, ...$this->extractBodytextLinks((string)$row['bodytext'])];
    }

    /**
     * @return list<array{text: string, href: string}>
     */
    private function extractBodytextLinks(string $bodytext): array
    {
        $xpath = $this->createXPath($bodytext);
        $links = [];
        foreach ($xpath->query('//a[@href]') ?: [] as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            $text = trim($node->textContent);
            if ($text !== '') {
                $links[] = ['text' => $text, 'href' => $node->getAttribute('href')];
            }
        }

        return $links;
    }

    /**
     * @return list<array{cellTexts: list<string>}>
     */
    private function buildTableFacts(string $bodytext): array
    {
        $xpath = $this->createXPath($bodytext);
        $tables = [];
        foreach ($xpath->query('//table') ?: [] as $table) {
            if (!$table instanceof \DOMElement) {
                continue;
            }
            $cellTexts = [];
            foreach ($xpath->query('.//td | .//th', $table) ?: [] as $cell) {
                if (!$cell instanceof \DOMElement) {
                    continue;
                }
                $text = trim($cell->textContent);
                if ($text !== '') {
                    $cellTexts[] = $text;
                }
            }
            if ($cellTexts !== []) {
                $tables[] = ['cellTexts' => $cellTexts];
            }
        }

        return $tables;
    }

    /**
     * The stored values of the text fields the type of the element shows. The scan compares a node it found between
     * the markers of the element with them to tell the markup of the editor from the one of the template.
     *
     * @param array<string, mixed> $row a tt_content row
     * @return list<string>
     */
    private function buildMarkupFacts(array $row): array
    {
        if (!$this->tcaSchemaFactory->has('tt_content')) {
            return [];
        }
        $schema = $this->tcaSchemaFactory->get('tt_content');
        $type = (string)($row['CType'] ?? '');
        if ($schema->hasSubSchema($type)) {
            $schema = $schema->getSubSchema($type);
        }

        $markup = [];
        $textFields = $schema->getFields(
            static fn(FieldTypeInterface $field): bool => $field->getName() !== self::INTERNAL_NOTE_FIELD
                && $field->isType(TableColumnType::TEXT, TableColumnType::INPUT)
        );
        foreach ($textFields as $field) {
            $value = trim((string)($row[$field->getName()] ?? ''));
            if ($value !== '') {
                $markup[] = $value;
            }
        }

        return $markup;
    }

    private function createXPath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        if (trim($html) !== '') {
            $previousErrorHandling = libxml_use_internal_errors(true);
            $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_use_internal_errors($previousErrorHandling);
        }

        return new \DOMXPath($document);
    }

    /**
     * @param list<int> $contentUids
     * @return array<int, list<array{hasAltData: bool, alternative: string, title: string, fileName: string, matchers: list<string>, isDecorative: bool}>>
     */
    private function getImageFactsGroupedByContentElement(array $contentUids): array
    {
        if ($contentUids === []) {
            return [];
        }

        $grouped = [];
        foreach ($this->pageContentRecords->fileReferencesOf($contentUids) as $reference) {
            $imageFact = $this->buildImageFact($reference);
            if ($imageFact !== null) {
                $grouped[(int)$reference['uid_foreign']][] = $imageFact;
            }
        }

        return $grouped;
    }

    /**
     * @param array<string, mixed> $reference the reference row, in a workspace the overlaid version
     * @return array{hasAltData: bool, alternative: string, title: string, fileName: string, matchers: list<string>, isDecorative: bool}|null
     */
    private function buildImageFact(array $reference): ?array
    {
        try {
            // Built from the row, not by uid: in a workspace the uid is the one of the live reference.
            $fileReference = $this->resourceFactory->createFileReferenceObject($reference);
        } catch (ResourceDoesNotExistException) {
            return null;
        }

        return [
            'hasAltData' => trim($fileReference->getAlternative()) !== '',
            'alternative' => $fileReference->getAlternative(),
            'title' => $fileReference->getTitle(),
            'fileName' => $fileReference->getOriginalFile()->getName(),
            'matchers' => $this->getFileMatchers($fileReference->getOriginalFile()),
            // The flag of the reference itself: the file metadata has none.
            'isDecorative' => (int)$fileReference->getReferenceProperty('tx_a11ybydefault_decorative') === 1,
        ];
    }

    /**
     * @return list<string>
     */
    private function getFileMatchers(File $originalFile): array
    {
        $matchers = [$originalFile->getName()];
        foreach ($this->processedFileRepository->findAllByOriginalFile($originalFile) as $processedFile) {
            $matchers[] = $processedFile->getName();
        }

        return $matchers;
    }
}
