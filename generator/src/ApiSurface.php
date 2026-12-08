<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

/**
 * The public PHP API of the SDK as "Class::method(signature): return" lines, used to classify a change
 * as major / minor / patch.
 */
final class ApiSurface
{
    /** @return array<string, string> key ("Fqcn::method") => signature */
    public static function extract(string $srcDir, string $rootNamespace = 'Sevj\\HubSpot\\'): array
    {
        $surface = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($srcDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $class = $rootNamespace . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen(rtrim($srcDir, '/')) + 1));
            if (!class_exists($class) && !interface_exists($class) && !trait_exists($class) && !enum_exists($class)) {
                continue;
            }
            $r = new \ReflectionClass($class);
            if (str_contains((string) $r->getDocComment(), '@internal')) {
                continue;
            }
            $surface[$class] = self::kind($r);
            foreach ($r->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
                if ($m->getDeclaringClass()->getName() !== $class && !$r->isTrait() && $m->getDeclaringClass()->isInterface()) {
                    continue;
                }
                $surface[$class . '::' . $m->getName()] = self::signature($m);
            }
            foreach ($r->getProperties(\ReflectionProperty::IS_PUBLIC) as $p) {
                if (!$p->isPromoted()) {
                    $surface[$class . '::$' . $p->getName()] = (string) $p->getType();
                }
            }
            foreach ($r->getReflectionConstants(\ReflectionClassConstant::IS_PUBLIC) as $c) {
                $surface[$class . '::' . $c->getName()] = 'const ' . var_export($c->getValue(), true);
            }
        }
        ksort($surface);

        return $surface;
    }

    /** @param array<string, string> $surface */
    public static function write(array $surface, string $file): void
    {
        $lines = [];
        foreach ($surface as $key => $sig) {
            $lines[] = $key . "\t" . $sig;
        }
        file_put_contents($file, implode("\n", $lines) . "\n");
    }

    /** @return array<string, string> */
    public static function read(string $file): array
    {
        $surface = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            [$key, $sig] = explode("\t", $line, 2) + [1 => ''];
            $surface[$key] = $sig;
        }

        return $surface;
    }

    /**
     * @param array<string, string> $old
     * @param array<string, string> $new
     * @return array{bump: string, removed: array<string, string>, changed: array<string, array{string, string}>, added: array<string, string>}
     */
    public static function diff(array $old, array $new): array
    {
        $removed = array_diff_key($old, $new);
        $added = array_diff_key($new, $old);
        $changed = [];
        foreach (array_intersect_key($old, $new) as $key => $sig) {
            if ($sig !== $new[$key] && !self::isCompatible($sig, $new[$key])) {
                $changed[$key] = [$sig, $new[$key]];
            } elseif ($sig !== $new[$key]) {
                $added[$key] = $new[$key] . '   (was: ' . $sig . ')';
            }
        }

        return [
            'bump' => $removed !== [] || $changed !== [] ? 'major' : ($added !== [] ? 'minor' : 'patch'),
            'removed' => $removed,
            'changed' => $changed,
            'added' => $added,
        ];
    }

    /** @param array{bump: string, removed: array, changed: array, added: array} $diff */
    public static function markdown(array $diff, int $limit = 200): string
    {
        $out = "**Suggested release: {$diff['bump']}**\n\n";
        $section = static function (string $title, array $items, callable $fmt) use (&$out, $limit): void {
            if ($items === []) {
                return;
            }
            $out .= "<details><summary>{$title} (" . count($items) . ")</summary>\n\n```\n";
            foreach (array_slice($items, 0, $limit, true) as $key => $value) {
                $out .= $fmt($key, $value) . "\n";
            }
            if (count($items) > $limit) {
                $out .= '... ' . (count($items) - $limit) . " more\n";
            }
            $out .= "```\n</details>\n\n";
        };
        $section('Breaking: removed', $diff['removed'], static fn ($k, $v) => "- {$k}  {$v}");
        $section('Breaking: changed', $diff['changed'], static fn ($k, $v) => "~ {$k}\n    before: {$v[0]}\n    after:  {$v[1]}");
        $section('Added', $diff['added'], static fn ($k, $v) => "+ {$k}  {$v}");

        return $out;
    }

    /**
     * Compatible change: only new optional parameters appended at the end, same return type.
     */
    private static function isCompatible(string $old, string $new): bool
    {
        if (!preg_match('/^(.*)\((.*)\)(.*)$/', $old, $o) || !preg_match('/^(.*)\((.*)\)(.*)$/', $new, $n)) {
            return false;
        }
        if ($o[1] !== $n[1] || $o[3] !== $n[3]) {
            return false;
        }
        $oldParams = $o[2] === '' ? [] : explode(', ', $o[2]);
        $newParams = $n[2] === '' ? [] : explode(', ', $n[2]);
        if (array_slice($newParams, 0, count($oldParams)) !== $oldParams) {
            return false;
        }
        foreach (array_slice($newParams, count($oldParams)) as $extra) {
            if (!str_contains($extra, ' = ')) {
                return false;
            }
        }

        return true;
    }

    private static function kind(\ReflectionClass $r): string
    {
        return match (true) {
            $r->isInterface() => 'interface',
            $r->isTrait() => 'trait',
            $r->isEnum() => 'enum',
            default => ($r->isFinal() ? 'final ' : '') . ($r->isAbstract() ? 'abstract ' : '') . 'class',
        };
    }

    private static function signature(\ReflectionMethod $m): string
    {
        $params = [];
        foreach ($m->getParameters() as $p) {
            $s = ($p->hasType() ? $p->getType() . ' ' : '') . ($p->isVariadic() ? '...' : '') . '$' . $p->getName();
            if ($p->isDefaultValueAvailable()) {
                $s .= ' = ' . ($p->isDefaultValueConstant() ? $p->getDefaultValueConstantName() : str_replace("\n", '', var_export($p->getDefaultValue(), true)));
            }
            $params[] = $s;
        }

        return ($m->isStatic() ? 'static ' : '') . $m->getName() . '(' . implode(', ', $params) . ')' . ($m->hasReturnType() ? ': ' . $m->getReturnType() : '');
    }
}
