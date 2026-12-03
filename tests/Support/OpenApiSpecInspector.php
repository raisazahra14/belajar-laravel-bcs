<?php

namespace Tests\Support;

use RuntimeException;

class OpenApiSpecInspector
{
    private ?string $openApiVersion = null;

    /** @var array<string, list<string>> */
    private array $operations = [];

    /** @var list<string> */
    private array $duplicatePaths = [];

    /** @var list<string> */
    private array $duplicateOperations = [];

    /** @var array<string, list<string>> */
    private array $components = [];

    /** @var list<string> */
    private array $references = [];

    /** @var list<string> */
    private const HTTP_METHODS = ['get', 'post', 'put', 'patch', 'delete', 'options', 'head', 'trace'];

    private function __construct(string $yaml)
    {
        $this->parse($yaml);
    }

    public static function fromFile(string $path): self
    {
        $contents = @file_get_contents($path);
        if (! is_string($contents)) {
            throw new RuntimeException("Tidak dapat membaca spesifikasi OpenAPI di {$path}.");
        }

        return new self($contents);
    }

    public static function fromYaml(string $yaml): self
    {
        return new self($yaml);
    }

    public function openApiVersion(): ?string
    {
        return $this->openApiVersion;
    }

    /** @return array<string, list<string>> */
    public function operations(): array
    {
        return $this->operations;
    }

    /** @return list<string> */
    public function duplicatePaths(): array
    {
        return $this->duplicatePaths;
    }

    /** @return list<string> */
    public function duplicateOperations(): array
    {
        return $this->duplicateOperations;
    }

    /** @return array<string, list<string>> */
    public function components(): array
    {
        return $this->components;
    }

    /** @return list<string> */
    public function references(): array
    {
        return $this->references;
    }

    /** @return list<string> */
    public function missingReferences(): array
    {
        $missing = [];

        foreach (array_values(array_unique($this->references)) as $ref) {
            $segments = explode('/', $ref);
            if (count($segments) !== 4 || $segments[0] !== '#' || $segments[1] !== 'components') {
                $missing[] = $ref;

                continue;
            }

            $section = $segments[2];
            $name = $segments[3];
            $defined = $this->components[$section] ?? [];

            if (! in_array($name, $defined, true)) {
                $missing[] = $ref;
            }
        }

        return $missing;
    }

    private function parse(string $yaml): void
    {
        $lines = preg_split("/\r\n|\n|\r/", $yaml) ?: [];
        $topSection = null;
        $currentPath = null;
        $currentComponentSection = null;
        $blockScalarIndent = null;

        foreach ($lines as $rawLine) {
            if (trim($rawLine) === '') {
                continue;
            }

            $indent = strlen($rawLine) - strlen(ltrim($rawLine, ' '));
            $trimmed = trim($rawLine);

            if ($blockScalarIndent !== null) {
                if ($indent > $blockScalarIndent) {
                    continue;
                }
                $blockScalarIndent = null;
            }

            if (str_starts_with($trimmed, '#')) {
                continue;
            }

            if (preg_match('/^openapi:\s*[\'"]?([^\'"\s#]+)[\'"]?/', $trimmed, $versionMatch) === 1 && $indent === 0) {
                $this->openApiVersion = $versionMatch[1];
            }

            if (preg_match('/\$ref:\s*[\'"]?(#\/[^\s\'"#\}]+)[\'"]?/', $trimmed, $refMatch) === 1) {
                $this->references[] = $refMatch[1];
            }

            if ($indent === 0 && preg_match('/^([A-Za-z0-9_-]+):\s*(.*)$/', $trimmed, $topMatch) === 1) {
                $topSection = $topMatch[1];
                $currentPath = null;
                $currentComponentSection = null;

                if ($this->startsBlockScalar($topMatch[2])) {
                    $blockScalarIndent = $indent;
                }

                continue;
            }

            if ($topSection === 'paths') {
                if ($indent === 2 && preg_match('/^(\/[^:\s]+):\s*(.*)$/', $trimmed, $pathMatch) === 1) {
                    $currentPath = $pathMatch[1];
                    if (array_key_exists($currentPath, $this->operations)) {
                        $this->duplicatePaths[] = $currentPath;
                    } else {
                        $this->operations[$currentPath] = [];
                    }

                    if ($this->startsBlockScalar($pathMatch[2])) {
                        $blockScalarIndent = $indent;
                    }

                    continue;
                }

                if ($indent === 4 && $currentPath !== null && preg_match('/^([A-Za-z]+):\s*(.*)$/', $trimmed, $methodMatch) === 1) {
                    $methodLower = strtolower($methodMatch[1]);
                    if (in_array($methodLower, self::HTTP_METHODS, true)) {
                        $methodUpper = strtoupper($methodLower);
                        if (in_array($methodUpper, $this->operations[$currentPath], true)) {
                            $this->duplicateOperations[] = "{$methodUpper} {$currentPath}";
                        } else {
                            $this->operations[$currentPath][] = $methodUpper;
                            sort($this->operations[$currentPath]);
                        }
                    }

                    if ($this->startsBlockScalar($methodMatch[2])) {
                        $blockScalarIndent = $indent;
                    }

                    continue;
                }
            }

            if ($topSection === 'components') {
                if ($indent === 2 && preg_match('/^([A-Za-z0-9_-]+):\s*(.*)$/', $trimmed, $sectionMatch) === 1) {
                    $currentComponentSection = $sectionMatch[1];
                    $this->components[$currentComponentSection] ??= [];

                    if ($this->startsBlockScalar($sectionMatch[2])) {
                        $blockScalarIndent = $indent;
                    }

                    continue;
                }

                if ($indent === 4 && $currentComponentSection !== null && preg_match('/^([A-Za-z0-9_.-]+):\s*(.*)$/', $trimmed, $itemMatch) === 1) {
                    $this->components[$currentComponentSection][] = $itemMatch[1];

                    if ($this->startsBlockScalar($itemMatch[2])) {
                        $blockScalarIndent = $indent;
                    }

                    continue;
                }
            }

            if (preg_match('/^[^:]+:\s*(.*)$/', $trimmed, $genericMatch) === 1 && $this->startsBlockScalar($genericMatch[1])) {
                $blockScalarIndent = $indent;
            }
        }
    }

    private function startsBlockScalar(string $valuePart): bool
    {
        $stripped = trim($valuePart);

        return (bool) preg_match('/^[|>][+-]?\d*(?:\s+#.*)?$/', $stripped);
    }
}
