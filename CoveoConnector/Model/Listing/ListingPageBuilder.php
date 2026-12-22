<?php
/**
 * Turns a Magento category into a Coveo listing page (Merchandising Hub).
 * The name carries the store code and category ID so the sync can find its own pages again.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Model\Listing;

class ListingPageBuilder
{
    const RULE_NAME = 'Magento category';
    const MAX_NAME_LENGTH = 255;

    /**
     * @param array $category {id, name, path, url}
     * @param string $prefix
     * @param string $storeCode
     * @param string $trackingId
     * @param string $field
     * @return array
     */
    public function build(array $category, string $prefix, string $storeCode, string $trackingId, string $field): array
    {
        return [
            'name' => $this->buildName($category, $prefix, $storeCode),
            'trackingId' => $trackingId,
            'patterns' => [['url' => $category['url']]],
            'pageRules' => [[
                'name' => self::RULE_NAME,
                'filters' => [[
                    'fieldName' => $field,
                    'operator' => 'isExactly',
                    'value' => ['type' => 'string', 'value' => $category['path']],
                ]],
            ]],
        ];
    }

    /**
     * "Magento [default] Power Tools > Drills (#42)"
     *
     * @param array $category
     * @param string $prefix
     * @param string $storeCode
     * @return string
     */
    public function buildName(array $category, string $prefix, string $storeCode): string
    {
        $head = $this->ownerTag($prefix, $storeCode) . ' ';
        $tail = ' (#' . (int)$category['id'] . ')';
        $label = str_replace('|', ' > ', (string)$category['path']);
        $room = self::MAX_NAME_LENGTH - mb_strlen($head) - mb_strlen($tail);
        if (mb_strlen($label) > $room) {
            $label = '…' . mb_substr($label, -($room - 1));
        }
        return $head . $label . $tail;
    }

    /**
     * Category ID of a page this store owns, or null for any other page.
     *
     * @param string $name
     * @param string $prefix
     * @param string $storeCode
     * @return int|null
     */
    public function parseOwnedCategoryId(string $name, string $prefix, string $storeCode): ?int
    {
        $tag = $this->ownerTag($prefix, $storeCode) . ' ';
        if (strpos($name, $tag) !== 0) {
            return null;
        }
        return preg_match('/ \(#(\d+)\)$/', $name, $m) ? (int)$m[1] : null;
    }

    /**
     * Does a page in Coveo differ from the one we would send.
     *
     * @param array $existing Page from Coveo
     * @param array $wanted Page from build()
     * @return bool
     */
    public function differs(array $existing, array $wanted): bool
    {
        return $this->fingerprint($existing) !== $this->fingerprint($wanted);
    }

    /**
     * @param string $prefix
     * @param string $storeCode
     * @return string
     */
    private function ownerTag(string $prefix, string $storeCode): string
    {
        return $prefix . ' [' . $storeCode . ']';
    }

    /**
     * The parts the sync manages: name, URLs and filters.
     *
     * @param array $page
     * @return string
     */
    private function fingerprint(array $page): string
    {
        $urls = array_map(function ($p) {
            return rtrim((string)($p['url'] ?? ''), '/');
        }, $page['patterns'] ?? []);
        sort($urls);

        $filters = [];
        foreach ($page['pageRules'] ?? [] as $rule) {
            foreach ($rule['filters'] ?? [] as $f) {
                $filters[] = [
                    (string)($f['fieldName'] ?? ''),
                    (string)($f['operator'] ?? ''),
                    (string)($f['value']['value'] ?? ''),
                ];
            }
        }
        sort($filters);

        return json_encode([(string)($page['name'] ?? ''), $urls, $filters]);
    }
}
