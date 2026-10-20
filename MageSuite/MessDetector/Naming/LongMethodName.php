<?php

declare(strict_types=1);

namespace MageSuite\MessDetector\Naming;

class LongMethodName extends \PHPMD\AbstractRule implements \PHPMD\Rule\FunctionAware, \PHPMD\Rule\MethodAware
{
    protected const TEST_CLASS_NAME_SUFFIX = 'Test';
    protected const TEST_CASE_CLASSES_PROPERTY = 'testCaseClasses';

    protected \PHPMD\Rule\Naming\LongMethodName $originalRule;

    public function __construct()
    {
        $this->originalRule = new \PHPMD\Rule\Naming\LongMethodName();
    }

    public function addProperty(string $name, bool|int|string $value): void
    {
        parent::addProperty($name, $value);

        if ($name === self::TEST_CASE_CLASSES_PROPERTY) {
            return;
        }

        $this->originalRule->addProperty($name, $value);
    }

    public function apply(\PHPMD\AbstractNode $node): void
    {
        if ($this->isDeclaredInTestCase($node)) {
            return;
        }

        foreach ($this->getOriginalRuleViolations($node) as $originalRuleViolation) {
            $this->addViolation($node, $originalRuleViolation->getArgs() ?? [], $originalRuleViolation->getMetric());
        }
    }

    protected function getOriginalRuleViolations(\PHPMD\AbstractNode $node): \ArrayIterator
    {
        $originalRuleReport = new \PHPMD\Report();
        $this->originalRule->setReport($originalRuleReport);
        $this->originalRule->apply($node);

        return $originalRuleReport->getRuleViolations();
    }

    protected function isDeclaredInTestCase(\PHPMD\AbstractNode $node): bool
    {
        if (!$node instanceof \PHPMD\Node\MethodNode) {
            return false;
        }

        $class = $node->getNode()->getParent();
        if (!$class instanceof \PDepend\Source\AST\ASTClass) {
            return false;
        }

        return str_ends_with((string)$node->getParentName(), self::TEST_CLASS_NAME_SUFFIX) || $this->extendsTestCaseClass($class);
    }

    protected function extendsTestCaseClass(\PDepend\Source\AST\ASTClass $class): bool
    {
        $testCaseClasses = $this->getTestCaseClasses();

        foreach ($class->getParentClasses() as $parentClass) {
            if (in_array($parentClass->getNamespacedName(), $testCaseClasses, true)) {
                return true;
            }
        }

        return false;
    }

    protected function getTestCaseClasses(): array
    {
        return array_map('trim', explode(',', $this->getStringProperty(self::TEST_CASE_CLASSES_PROPERTY, '')));
    }
}
