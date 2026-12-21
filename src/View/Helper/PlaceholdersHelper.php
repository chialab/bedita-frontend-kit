<?php
declare(strict_types=1);

namespace Chialab\FrontendKit\View\Helper;

use BEdita\Placeholders\Model\Behavior\PlaceholdersBehavior;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\View\Helper;
use InvalidArgumentException;
use Iterator;

/**
 * Placeholders helper.
 */
class PlaceholdersHelper extends Helper
{
    use LocatorAwareTrait;

    /**
     * @inheritDoc
     */
    protected array $_defaultConfig = [
        'relation' => 'placeholder',
        'extract' => null,
        'template' => null,
        'decodeParams' => false,
    ];

    /**
     * Decode placeholder params, stored as a JSON string, into an array.
     *
     * @param mixed $params Placeholder custom params.
     * @return array Decoded params, or an empty array if they are missing or not a JSON object.
     */
    public static function decodeParams(mixed $params): array
    {
        if (is_array($params)) {
            return $params;
        }
        if (!is_string($params) || $params === '') {
            return [];
        }

        $decoded = json_decode($params, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Get a list of template paths to check.
     *
     * @param \Cake\Datasource\EntityInterface $entity Parent entity.
     * @param string $field Field.
     * @param \Cake\Datasource\EntityInterface $placeholder Entity referenced in the placeholder.
     * @param mixed $params Placeholder custom params.
     * @return array<string>
     */
    public function getTemplatePaths(EntityInterface $entity, string $field, EntityInterface $placeholder, mixed $params = null): array
    {
        $type = $placeholder->get('type') ?: 'objects';
        /** @var \BEdita\Core\Model\Table\ObjectTypesTable $ObjectTypes */
        $ObjectTypes = $this->fetchTable('ObjectTypes');
        $objectType = $ObjectTypes->get($type);

        $paths = [];
        foreach ($objectType->getFullInheritanceChain() as $type) {
            $paths[] = sprintf('Placeholders/%s', $type->name);
        }

        return $paths;
    }

    /**
     * Get template for placeholder rendering.
     *
     * @param \Cake\Datasource\EntityInterface $entity Parent entity.
     * @param string $field Field.
     * @param \Cake\Datasource\EntityInterface $placeholder Entity referenced in the placeholder.
     * @param mixed $params Placeholder custom params.
     * @return string|null
     */
    public function getTemplate(EntityInterface $entity, string $field, EntityInterface $placeholder, mixed $params = null): string|null
    {
        foreach ($this->getTemplatePaths($entity, $field, $placeholder, $params) as $element) {
            if ($this->getView()->elementExists($element)) {
                return $element;
            }
        }

        return null;
    }

    /**
     * Extract placeholders in a field, and invoke `$callback` for each instance, and return templated contents.
     *
     * @param \Cake\Datasource\EntityInterface $entity Parent entity.
     * @param string $field String name.
     * @param array<\Cake\Datasource\EntityInterface> $placeholders Entities referenced as placeholders.
     * @param callable $callback Callback to be invoked for each instance of placeholder. This is supposed to return the templated placeholder.
     * @return mixed Templated field contents.
     */
    public static function defaultTemplater(EntityInterface $entity, string $field, array $placeholders, callable $callback): mixed
    {
        $contents = $entity->get($field);
        if (!is_string($contents) || empty($contents) || empty($placeholders)) {
            return $contents;
        }

        $deltas = [];
        $extracted = PlaceholdersBehavior::extractPlaceholders($entity, [$field]);
        $getInfo = function (array $extracted, int $id, string $field): array {
            foreach ($extracted as $it) {
                if ($it['id'] === $id) {
                    return $it['params'][$field] ?? [];
                }
            }

            return [];
        };

        foreach ($placeholders as $placeholder) {
            $info = $getInfo($extracted, $placeholder['id'], $field);
            foreach ($info as $i) {
                $offset = $i['offset'];
                $delta = array_sum(array_filter(
                    $deltas,
                    fn(int $pos): bool => $pos < $offset,
                    ARRAY_FILTER_USE_KEY,
                ));
                $length = $i['length'];
                $params = $i['params'] ?? null;

                $replacement = $callback($placeholder, $params);

                $contents = mb_substr($contents, 0, $offset + $delta) . $replacement . mb_substr($contents, $offset + $delta + $length);

                $deltas[$offset] = mb_strlen($replacement) - $length;
            }
        }

        return $contents;
    }

    /**
     * Template an entity's field with placeholders.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity.
     * @param string $field Field to be templated.
     * @return mixed
     */
    public function template(EntityInterface $entity, string $field): mixed
    {
        $relation = $this->getConfigOrFail('relation');
        $placeholder = $entity->get($relation);
        if ($placeholder instanceof Iterator) {
            $placeholder = iterator_to_array($placeholder);
        } elseif (!is_array($placeholder) && $placeholder !== null) {
            throw new InvalidArgumentException(
                sprintf('Expected property "%s" to be an iterable, got "%s"', $relation, is_object($placeholder) ? get_class($placeholder) : gettype($placeholder)),
            );
        }

        $extract = $this->getConfig('extract', [static::class, 'defaultTemplater']);
        $template = $this->getConfig('template', [$this, 'getTemplate']);
        $decodeParams = (bool)$this->getConfig('decodeParams');

        return $extract($entity, $field, (array)$placeholder, function (EntityInterface $placeholder, $params = null) use ($entity, $field, $template, $decodeParams): string {
            if ($decodeParams) {
                $params = static::decodeParams($params);
            }
            $element = $template($entity, $field, $placeholder, $params);

            return $this->getView()->element($element, [
                'object' => $placeholder,
                'params' => $params,
                'parent' => $entity,
                'field' => $field,
            ]);
        });
    }
}
