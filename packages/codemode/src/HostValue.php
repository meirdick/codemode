<?php

declare(strict_types=1);

namespace CodeMode;

use ReflectionClass;
use ReflectionReference;

/**
 * Frees a value that the host gave (a tool result) without deep C recursion.
 *
 * PHP frees a nested array or a chain of objects recursively in C. A tool
 * result of 200,000 nested arrays, or a chain of 200,000 objects, overflows
 * the C stack when its last reference goes, and PHP dies by SIGSEGV. Each
 * runner drops a tool result through release() (README.md, "No core
 * dumps").
 *
 * The walk holds each child on its own stack before it drops the parent, so
 * no free goes deeper than one level. It walks arrays and the properties of
 * objects of any class ((array) cast: private and protected ones too, and
 * the storage of an ArrayObject). It visits an object once, so a cycle ends.
 * It does not walk what PHP keeps outside properties (the bound values of a
 * Closure, a Generator, an SplObjectStorage), and it does not initialize a
 * lazy object. A copy that the host keeps is not freed: the walk then only
 * drops this reference.
 */
final class HostValue
{
    private function __construct() {}

    /** Free the value one level at a time. The variable is null afterwards. */
    public static function release(mixed &$value): void
    {
        if (! is_array($value) && ! is_object($value)) {
            $value = null;

            return;
        }
        $stack = [$value];
        $value = null;
        // One bit for each object id that was walked: a few bytes, also for millions of objects.
        $objects = '';
        /** @var array<string, true> $references ids of the PHP references that were walked */
        $references = [];

        while ($stack !== []) {
            $item = array_pop($stack);
            if (is_object($item)) {
                $id = spl_object_id($item);
                $byte = $id >> 3;
                if ($byte >= strlen($objects)) {
                    $objects .= str_repeat("\0", max($byte + 1 - strlen($objects), strlen($objects)));
                }
                $bits = ord($objects[$byte]);
                if (($bits & (1 << ($id & 7))) !== 0 || self::isLazy($item)) {
                    $item = null;

                    continue;
                }
                $objects[$byte] = chr($bits | (1 << ($id & 7)));
                $children = (array) $item;
            } else {
                $children = $item;
            }
            $item = null;
            foreach ($children as $key => $child) {
                if (is_object($child)) {
                    $stack[] = $child;
                } elseif (is_array($child) && $child !== []) {
                    // A PHP reference can make an array hold itself: walk each reference once.
                    $reference = ReflectionReference::fromArrayElement($children, $key);
                    if ($reference !== null) {
                        if (isset($references[$reference->getId()])) {
                            continue;
                        }
                        $references[$reference->getId()] = true;
                    }
                    $stack[] = $child;
                }
            }
            $child = null;
            $children = null;
        }
    }

    /** True for a lazy object (PHP 8.4) that is not initialized: reading its properties would run its initializer. */
    private static function isLazy(object $object): bool
    {
        return PHP_VERSION_ID >= 80400 && (new ReflectionClass($object))->isUninitializedLazyObject($object);
    }
}
