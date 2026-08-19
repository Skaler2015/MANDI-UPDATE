<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Seo;

/**
 * JSON-LD structured data (brief §28).
 *
 * Deliberately conservative. Only three types are emitted:
 *
 *   - **WebSite** with a SearchAction, once, on the homepage;
 *   - **BreadcrumbList**, matching the breadcrumbs the page actually shows;
 *   - **Dataset** on price pages, because that is what these pages are — a
 *     tabulation of published market prices.
 *
 * What is *not* emitted matters as much: no Product/Offer (nothing is for sale
 * here and an Offer would imply a purchasable price), no AggregateRating, and
 * no Article on pages that carry no editorial writing. `license` is only
 * included when an administrator has configured the source licence URL, since
 * claiming a licence that has not been verified would be worse than omitting it.
 */
final class SchemaBuilder
{
    /** @var list<array<string,mixed>> */
    private array $nodes = [];

    public function __construct(private readonly string $baseUrl)
    {
    }

    public function website(string $siteName, string $description): self
    {
        $this->nodes[] = [
            '@type'       => 'WebSite',
            '@id'         => $this->baseUrl . '/#website',
            'name'        => $siteName,
            'url'         => $this->baseUrl . '/',
            'description' => $description,
            'inLanguage'  => 'hi-IN',
            'potentialAction' => [
                '@type'       => 'SearchAction',
                'target'      => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => $this->baseUrl . '/search/?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];

        return $this;
    }

    /** @param list<array{label:string,url:string|null}> $breadcrumbs */
    public function breadcrumbs(array $breadcrumbs, string $currentUrl): self
    {
        if (count($breadcrumbs) < 2) {
            return $this;
        }

        $items = [];
        foreach ($breadcrumbs as $index => $crumb) {
            $url = $crumb['url'] ?? null;

            $items[] = [
                '@type'    => 'ListItem',
                'position' => $index + 1,
                'name'     => $crumb['label'],
                'item'     => $url === null ? $currentUrl : $this->absolute($url),
            ];
        }

        $this->nodes[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $items];

        return $this;
    }

    /**
     * A price page as a Dataset.
     *
     * @param string|null $temporalStart earliest price date shown (Y-m-d)
     * @param string|null $temporalEnd   latest price date shown (Y-m-d)
     */
    public function dataset(
        string $name,
        string $description,
        string $url,
        ?string $temporalStart = null,
        ?string $temporalEnd = null,
        ?string $spatialName = null,
        ?string $licenseUrl = null,
        string $publisher = 'MandiUpdate',
        string $sourceUrl = 'https://data.gov.in'
    ): self {
        $node = [
            '@type'       => 'Dataset',
            'name'        => $name,
            'description' => $description,
            'url'         => $this->absolute($url),
            'inLanguage'  => 'hi-IN',
            'isAccessibleForFree' => true,
            'creator'     => [
                '@type' => 'Organization',
                'name'  => 'Government of India Open Data Platform',
                'url'   => $sourceUrl,
            ],
            'publisher'   => [
                '@type' => 'Organization',
                'name'  => $publisher,
                'url'   => $this->baseUrl . '/',
            ],
            'isBasedOn'   => $sourceUrl,
            'keywords'    => ['मंडी भाव', 'mandi price', 'agricultural market price', 'India'],
        ];

        if ($temporalStart !== null && $temporalEnd !== null) {
            $node['temporalCoverage'] = $temporalStart === $temporalEnd
                ? $temporalStart
                : $temporalStart . '/' . $temporalEnd;
        }

        if ($spatialName !== null && $spatialName !== '') {
            $node['spatialCoverage'] = ['@type' => 'Place', 'name' => $spatialName];
        }

        // Only stated when an administrator has confirmed and configured it.
        if ($licenseUrl !== null && $licenseUrl !== '') {
            $node['license'] = $licenseUrl;
        }

        $this->nodes[] = $node;

        return $this;
    }

    public function isEmpty(): bool
    {
        return $this->nodes === [];
    }

    /** Renders a single <script type="application/ld+json"> block, or ''. */
    public function render(): string
    {
        if ($this->nodes === []) {
            return '';
        }

        $graph = ['@context' => 'https://schema.org', '@graph' => $this->nodes];

        $json = json_encode(
            $graph,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        return $json === false
            ? ''
            : '<script type="application/ld+json" ' . \MandiUpdate\Core\Security::nonceAttribute() . '>' . $json . '</script>';
    }

    private function absolute(string $path): string
    {
        return str_starts_with($path, 'http') ? $path : $this->baseUrl . '/' . ltrim($path, '/');
    }
}
