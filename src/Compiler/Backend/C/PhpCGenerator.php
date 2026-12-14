<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Backend\C;

use Cyonima\Compiler\CallableType;
use Cyonima\Compiler\CompilerException;
use Cyonima\Compiler\Native\NativeModule;
use Cyonima\Compiler\Semantic\ClassInfo;
use Cyonima\Compiler\Semantic\FunctionInfo;
use Cyonima\Compiler\Ir\AppendInstruction;
use Cyonima\Compiler\Ir\ArrayInstruction;
use Cyonima\Compiler\Ir\AssignInstruction;
use Cyonima\Compiler\Ir\BinaryInstruction;
use Cyonima\Compiler\Ir\CallInstruction;
use Cyonima\Compiler\Ir\CaptureExceptionInstruction;
use Cyonima\Compiler\Ir\CaptureExceptionObjectInstruction;
use Cyonima\Compiler\Ir\CellOperand;
use Cyonima\Compiler\Ir\ClosureCallInstruction;
use Cyonima\Compiler\Ir\ClosureCreateInstruction;
use Cyonima\Compiler\Ir\CloneInstruction;
use Cyonima\Compiler\Ir\ConstantOperand;
use Cyonima\Compiler\Ir\EchoInstruction;
use Cyonima\Compiler\Ir\ExceptionCheckInstruction;
use Cyonima\Compiler\Ir\EnumNameInstruction;
use Cyonima\Compiler\Ir\EnumValueInstruction;
use Cyonima\Compiler\Ir\EnumFromInstruction;
use Cyonima\Compiler\Ir\ExceptionMatchInstruction;
use Cyonima\Compiler\Ir\GcInstruction;
use Cyonima\Compiler\Ir\HasIndexInstruction;
use Cyonima\Compiler\Ir\IndexInstruction;
use Cyonima\Compiler\Ir\Instruction;
use Cyonima\Compiler\Ir\InstanceofInstruction;
use Cyonima\Compiler\Ir\IrFunction;
use Cyonima\Compiler\Ir\IrClosure;
use Cyonima\Compiler\Ir\IrMethod;
use Cyonima\Compiler\Ir\IrParam;
use Cyonima\Compiler\Ir\IrProgram;
use Cyonima\Compiler\Ir\JumpIfFalseInstruction;
use Cyonima\Compiler\Ir\JumpIfNullInstruction;
use Cyonima\Compiler\Ir\JumpIfTrueInstruction;
use Cyonima\Compiler\Ir\JumpInstruction;
use Cyonima\Compiler\Ir\LabelInstruction;
use Cyonima\Compiler\Ir\MapIndexInstruction;
use Cyonima\Compiler\Ir\MapInstruction;
use Cyonima\Compiler\Ir\MapKeyInstruction;
use Cyonima\Compiler\Ir\MapValueInstruction;
use Cyonima\Compiler\Ir\MethodCallInstruction;
use Cyonima\Compiler\Ir\NewInstruction;
use Cyonima\Compiler\Ir\Operand;
use Cyonima\Compiler\Ir\ParentCallInstruction;
use Cyonima\Compiler\Ir\PropertyGetInstruction;
use Cyonima\Compiler\Ir\PropertySetInstruction;
use Cyonima\Compiler\Ir\ReturnInstruction;
use Cyonima\Compiler\Ir\SetIndexInstruction;
use Cyonima\Compiler\Ir\SetMapIndexInstruction;
use Cyonima\Compiler\Ir\StaticCallInstruction;
use Cyonima\Compiler\Ir\StaticPropertyGetInstruction;
use Cyonima\Compiler\Ir\StaticPropertySetInstruction;
use Cyonima\Compiler\Ir\SuspendExceptionInstruction;
use Cyonima\Compiler\Ir\ResumeExceptionInstruction;
use Cyonima\Compiler\Ir\TemporaryOperand;
use Cyonima\Compiler\Ir\ThrowInstruction;
use Cyonima\Compiler\Ir\ThrowObjectInstruction;
use Cyonima\Compiler\Ir\UnaryInstruction;
use Cyonima\Compiler\Ir\UncaughtExceptionInstruction;
use Cyonima\Compiler\Ir\UnionGetInstruction;
use Cyonima\Compiler\Ir\UnwrapNullableInstruction;
use Cyonima\Compiler\Ir\VariableOperand;

/**
 * Backend C11 de l’IR Cyonima.
 *
 * Le code produit est autonome : un seul fichier C, plus l’en-tête de runtime
 * `runtime/native/cyonima_runtime.h`. Aucune dépendance à PHP ni à GTK.
 */
final class PhpCGenerator
{
    private const UI_FUNCTIONS = [
        'ui_init',
        'ui_window',
        'ui_box',
        'ui_label',
        'ui_button',
        'ui_entry',
        'ui_check_button',
        'ui_check_active',
        'ui_set_check_active',
        'ui_progress_bar',
        'ui_progress_fraction',
        'ui_set_progress_fraction',
        'ui_separator',
        'ui_popover',
        'ui_popover_set_child',
        'ui_menu_button',
        'ui_menu_button_set_label',
        'ui_menu_button_set_popover',
        'ui_menu_button_popup',
        'ui_menu_button_popdown',
        'ui_menu',
        'ui_menu_bar',
        'ui_menu_add_item',
        'ui_menu_add_item_ex',
        'ui_menu_add_check_item',
        'ui_menu_add_radio_item',
        'ui_menu_set_check',
        'ui_menu_select_radio',
        'ui_menu_set_enabled',
        'ui_menu_is_enabled',
        'ui_menu_activate',
        'ui_menu_add_separator',
        'ui_menu_add_submenu',
        'ui_shortcut',
        'ui_image',
        'ui_scrolled',
        'ui_scrolled_set_child',
        'ui_string_list',
        'ui_string_list_append',
        'ui_string_list_count',
        'ui_string_list_item',
        'ui_string_list_on_changed',
        'ui_drop_down',
        'ui_drop_down_selected',
        'ui_set_drop_down_selected',
        'ui_drop_down_text',
        'ui_list_box',
        'ui_list_box_append',
        'ui_list_box_selected',
        'ui_list_box_select',
        'ui_list_box_mode',
        'ui_list_box_activate',
        'ui_list_view',
        'ui_list_view_selected',
        'ui_list_view_select',
        'ui_list_view_set_single_click',
        'ui_list_view_activate',
        'ui_set_name',
        'ui_set_size',
        'ui_add_class',
        'ui_set_tooltip',
        'ui_set_sensitive',
        'ui_add_css',
        'ui_append',
        'ui_set_child',
        'ui_present',
        'ui_set_text',
        'ui_label_text',
        'ui_entry_text',
        'ui_entry_set_text',
        'ui_activate_entry',
        'ui_set_visible',
        'ui_on_click',
        'ui_on_activate',
        'ui_after',
        'ui_click',
        'ui_on_click_closure',
        'ui_on_activate_closure',
        'ui_on_entry_changed_closure',
        'ui_on_toggle_closure',
        'ui_on_drop_down_change_closure',
        'ui_on_row_activated_closure',
        'ui_on_list_view_activated_closure',
        'ui_after_closure',
        'ui_game_area',
        'ui_game_on_draw_closure',
        'ui_game_start_closure',
        'ui_game_stop',
        'ui_game_queue_draw',
        'ui_game_focus',
        'game_key_down',
        'game_mouse_x',
        'game_mouse_y',
        'game_mouse_down',
        'game_canvas_width',
        'game_canvas_height',
        'game_clear',
        'game_rect',
        'game_circle',
        'game_line',
        'game_text',
        'game_push',
        'game_pop',
        'game_translate',
        'game_scale',
        'game_rotate',
        'game_draw_image',
        'game_draw_image_part',
        'game_draw_image_part_alpha',
        'game_image_width',
        'game_image_height',
        'gl_area',
        'gl_on_draw_closure',
        'gl_on_update_closure',
        'gl_start',
        'gl_stop',
        'gl_focus',
        'gl_clear',
        'gl_camera',
        'gl_cube',
        'gl_cube_rotated',
        'gl_line',
        'gl_grid',
        'gl_error',
        'gl_width',
        'gl_height',
        'ui_open_file',
        'ui_open_file_filtered',
        'ui_save_file',
        'ui_save_file_filtered',
        'ui_select_folder',
        'ui_clipboard_set',
        'ui_clipboard_get',
        'ui_notify',
        'ui_export_pdf',
        'ui_print',
        'ui_on_drop',
        'ui_quit',
        'ui_run',
    ];

    /** @var array<string, ClassInfo> */
    private array $classes = [];

    /** @var array<string, NativeModule> */
    private array $nativeModules = [];

    /** @var array<string, int> */
    private array $classIds = [];

    /** @var array<string, array{cases: array<string, int>, order: list<string>, line: int}> */
    private array $enums = [];

    /** @var null|array<string, string> */
    private ?array $closureCaptures = null;

    /** @var array<string, string> */
    private array $closureByRefCaptures = [];

    /** @var array<string, true> */
    private array $boxedVariables = [];

    /** @var array<string, true> */
    private array $byRefVariables = [];

    private ?string $currentReturnType = null;

    public function usesUi(IrProgram $program): bool
    {
        foreach ($this->allFunctions($program) as $function) {
            foreach ($function->instructions as $instruction) {
                if ($instruction instanceof CallInstruction
                    && in_array($instruction->name, self::UI_FUNCTIONS, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<IrFunction> */
    private function allFunctions(IrProgram $program): array
    {
        $functions = $program->functions;

        foreach ($program->methods as $method) {
            $functions[] = $method->function;
        }

        foreach ($program->closures as $closure) {
            $functions[] = $closure->function;
        }

        $functions[] = $program->main;

        return $functions;
    }

    /**
     * @param array<string, ClassInfo> $classes
     * @param array<string, NativeModule> $nativeModules
     */
    public function generate(
        IrProgram $program,
        ?bool $ui = null,
        array $classes = [],
        array $nativeModules = [],
        array $enums = [],
    ): string {
        $this->classes = $classes;
        $this->enums = $enums;
        $this->nativeModules = $nativeModules;
        $names = array_keys($classes);
        sort($names, SORT_STRING);
        $this->classIds = [];

        foreach ($names as $index => $name) {
            $this->classIds[$name] = $index;
        }

        $ui ??= $this->usesUi($program);
        $sections = [];
        $sections[] = <<<'C'
            /*
             * Programme natif généré par le compilateur Cyonima.
             * Sous-ensemble PHP strict — backend C11.
             */

            #ifndef _POSIX_C_SOURCE
            #define _POSIX_C_SOURCE 200809L
            #endif

            #include "cyonima_runtime.h"

            C;

        if ($ui) {
            $sections[] = '#include "cyonima_ui.h"';
        }

        foreach ($this->nativeModules as $module) {
            foreach ($module->includes() as $include) {
                $sections[] = $include;
            }

            $source = trim($module->source());

            if ($source !== '') {
                $sections[] = $source;
            }
        }

        $sections[] = $this->objectHeaderCode();
        $sections[] = $this->classIdentityCode();
        $enumCode = $this->enumCode();

        if ($enumCode !== '') {
            $sections[] = $enumCode;
        }

        $forward = [];

        foreach ($this->classes as $class) {
            $type = $this->classType($class->name);
            $forward[] = 'typedef struct ' . $type . ' ' . $type . ';';
        }

        if ($forward !== []) {
            $sections[] = implode("\n", $forward);
        }

        foreach ($this->classes as $class) {
            $sections[] = $this->classCode($class);
        }

        $enumBoxCode = $this->enumBoxStructsCode();

        if ($enumBoxCode !== '') {
            $sections[] = $enumBoxCode;
        }

        $staticCode = $this->staticPropertiesCode();

        if ($staticCode !== '') {
            $sections[] = $staticCode;
        }

        foreach ($program->closures as $closure) {
            $sections[] = $this->closureStructCode($closure);
        }

        foreach ($program->functions as $function) {
            $sections[] = $this->prototype($function);
        }

        foreach ($program->methods as $method) {
            $sections[] = $this->prototype($method->function);
        }

        foreach ($program->closures as $closure) {
            $sections[] = $this->closurePrototype($closure);
        }

        foreach ($this->classes as $class) {
            $sections[] = $this->vtableCode($class);
        }

        foreach ($this->classes as $class) {
            if ($class->isInterface) {
                continue;
            }

            $interfaceCode = $this->interfaceVtableCode($class);

            if ($interfaceCode !== '') {
                $sections[] = $interfaceCode;
            }
        }

        $enumInterfaceCode = $this->enumInterfaceCode();

        if ($enumInterfaceCode !== '') {
            $sections[] = $enumInterfaceCode;
        }

        if ($program->functions !== [] || $program->methods !== []
            || $program->closures !== []) {
            $sections[] = '';
        }

        if ($ui) {
            $wrappers = $this->handlerWrappers($program);

            if ($wrappers !== '') {
                $sections[] = $wrappers;
            }
        }

        foreach ($program->functions as $function) {
            $sections[] = $this->functionCode($function);
        }

        foreach ($program->methods as $method) {
            $sections[] = $this->functionCode($method->function);
        }

        foreach ($program->closures as $closure) {
            $sections[] = $this->closureCode($closure);
        }

        $sections[] = $this->mainCode($program->main);

        return implode("\n", $sections) . "\n";
    }

    private function interfaceCount(): int
    {
        $count = 0;

        foreach ($this->classes as $class) {
            if ($class->isInterface) {
                $count++;
            }
        }

        return $count;
    }

    private function objectHeaderCode(): string
    {
        $slots = max(1, $this->interfaceCount());

        return "typedef struct {\n"
            . "    void *cy_vtable;\n"
            . "    void *cy_ifaces[" . $slots . "];\n"
            . "    int cy_class_id;\n"
            . "} CyObjectHeader;";
    }

    private function enumCode(): string
    {
        if ($this->enums === []) {
            return '';
        }

        $lines = ['static const char *cy_enum_no_name(void) { return ""; }'];

        foreach ($this->enums as $name => $enum) {
            $function = 'cy_enum_name_' . $this->identifier($name);
            $lines[] = 'static const char *' . $function . '(cy_int value) {';
            $lines[] = '    switch (value) {';

            foreach ($enum['cases'] as $case => $ordinal) {
                $lines[] = '        case ' . $ordinal . ': return ' . $this->cString($case) . ';';
            }

            $lines[] = '        default: return "";';
            $lines[] = '    }';
            $lines[] = '}';

            $backing = $enum['backing'] ?? null;

            if ($backing === null) {
                continue;
            }

            $identifier = $this->identifier($name);
            $returnType = $backing === 'string' ? 'const char *' : 'cy_int';
            $default = $backing === 'string' ? '""' : '0';
            $lines[] = 'static ' . $returnType . ' cy_enum_value_' . $identifier . '(cy_int value) {';
            $lines[] = '    switch (value) {';

            foreach ($enum['values'] as $case => $value) {
                $literal = $backing === 'string'
                    ? $this->cString((string) $value)
                    : (string) (int) $value;
                $lines[] = '        case ' . $enum['cases'][$case] . ': return ' . $literal . ';';
            }

            $lines[] = '        default: return ' . $default . ';';
            $lines[] = '    }';
            $lines[] = '}';
            $argumentType = $backing === 'string' ? 'const char *' : 'cy_int';
            $comparison = static function (string $value) use ($backing): string {
                return $backing === 'string'
                    ? 'strcmp(value, ' . $value . ') == 0'
                    : 'value == ' . $value;
            };

            foreach (['from' => false, 'try_from' => true] as $suffix => $try) {
                $lines[] = 'static ' . ($try ? 'CyOptInt' : 'cy_int') . ' cy_enum_' . $suffix . '_' . $identifier
                    . '(' . $argumentType . ' value) {';

                foreach ($enum['values'] as $case => $value) {
                    $literal = $backing === 'string'
                        ? $this->cString((string) $value)
                        : (string) (int) $value;
                    $matched = $try
                        ? '(CyOptInt){true, ' . $enum['cases'][$case] . '}'
                        : (string) $enum['cases'][$case];
                    $lines[] = '    if (' . $comparison($literal) . ') return ' . $matched . ';';
                }

                if (!$try) {
                    $lines[] = '    cy_throw_exception("valeur d\'enum inconnue");';
                }

                $lines[] = '    return ' . ($try ? '(CyOptInt){false, 0}' : '-1') . ';';
                $lines[] = '}';
            }
        }

        return implode("\n", $lines);
    }

    private function classIdentityCode(): string
    {
        $lines = ['enum {'];

        foreach ($this->classIds as $name => $id) {
            $lines[] = '    CY_CLASS_' . $this->identifier($name) . ' = ' . $id . ',';
        }

        $lines[] = '    CY_CLASS_COUNT = ' . count($this->classIds);
        $lines[] = '};';
        $lines[] = '';
        $lines[] = 'static const int cy_class_parents[' . max(1, count($this->classIds)) . '] = {';

        if ($this->classIds === []) {
            $lines[] = '    -1,';
        } else {
            foreach ($this->classIds as $name => $id) {
                $class = $this->classes[$name];
                $parentId = $class->parentName !== null
                    ? ($this->classIds[$class->parentName] ?? -1)
                    : -1;
                $lines[] = '    ' . $parentId . ',';
            }
        }

        $lines[] = '};';
        $lines[] = '';
        $lines[] = 'static bool cy_class_is_a(int child, int target)';
        $lines[] = '{';
        $lines[] = '    while (child >= 0) {';
        $lines[] = '        if (child == target) {';
        $lines[] = '            return true;';
        $lines[] = '        }';
        $lines[] = '';
        $lines[] = '        child = cy_class_parents[child];';
        $lines[] = '    }';
        $lines[] = '';
        $lines[] = '    return false;';
        $lines[] = '}';

        return implode("\n", $lines);
    }

    private function classCode(ClassInfo $class): string
    {
        $type = $this->classType($class->name);
        $lines = [
            'struct ' . $type . ' {',
            '    CyObjectHeader header;',
        ];

        foreach ($class->properties as $name => $propertyType) {
            $lines[] = '    ' . $this->cType($propertyType) . ' '
                . $this->property($name) . ';';
        }

        $lines[] = '};';
        $lines[] = '';
        $lines[] = 'static void cy_obj_mark_' . $this->identifier($class->name)
            . '(void *object)';
        $lines[] = '{';
        $lines[] = '    ' . $type . ' *self = (' . $type . ' *) object;';
        $hasReference = false;

        foreach ($class->properties as $name => $propertyType) {
            if ($this->isUnionType($propertyType)) {
                $lines[] = '    cy_mark_value(&self->'
                    . $this->property($name) . ');';
                $hasReference = true;
                continue;
            }

            if ($this->isGcReference($propertyType)) {
                $lines[] = '    cy_mark_pointer((void *) self->'
                    . $this->property($name) . ');';
                $hasReference = true;
            }
        }

        if (!$hasReference) {
            $lines[] = '    (void) self;';
        }

        $lines[] = '}';

        return implode("\n", $lines);
    }

    private function staticPropertyName(string $class, string $property): string
    {
        return 'cy_static_' . $this->identifier($class) . '_' . $this->identifier($property);
    }

    private function staticPropertiesCode(): string
    {
        $lines = [];

        foreach ($this->classes as $class) {
            if ($class->isInterface) {
                continue;
            }

            foreach ($class->staticProperties as $name => $type) {
                $owner = $class->staticPropertyOwners[$name] ?? $class->name;

                if ($owner !== $class->name) {
                    continue;
                }

                $default = $class->staticPropertyDefaults[$name] ?? null;
                $emptyCollection = $default !== null
                    && $default['value'] === []
                    && ($this->isListType($type) || $this->isMapType($type));
                $value = $default === null || $emptyCollection
                    ? $this->staticDefaultValue($type)
                    : $this->propertyDefaultValue($type, $default['type'], $default['value']);

                $lines[] = 'static ' . $this->cType($type) . ' '
                    . $this->staticPropertyName($owner, $name)
                    . ' = ' . $value . ';';
            }
        }

        return $lines === [] ? '' : implode("\n", $lines);
    }

    private function staticInitCode(): string
    {
        $lines = [];

        foreach ($this->classes as $class) {
            if ($class->isInterface) {
                continue;
            }

            foreach ($class->staticProperties as $name => $type) {
                $owner = $class->staticPropertyOwners[$name] ?? $class->name;

                if ($owner !== $class->name) {
                    continue;
                }

                $global = $this->staticPropertyName($owner, $name);

                if ($this->isListType($type)) {
                    $lines[] = '    ' . $global . ' = cy_array_new();';
                } elseif ($this->isMapType($type)) {
                    $lines[] = '    ' . $global . ' = cy_map_new();';
                }

                if ($this->rootKind($type) !== null) {
                    $lines[] = '    cy_add_root_slot((void *) &' . $global . ');';
                }
            }
        }

        return $lines === [] ? '' : implode("\n", $lines);
    }

    private function staticDefaultValue(string $type): string
    {
        if ($this->isNullableScalarType($type)) {
            return $this->nullableScalarNone($type);
        }

        if ($this->isNullableType($type)) {
            return 'NULL';
        }

        if ($this->isCallableType($type)
            || isset($this->classes[$type])
            || $this->isListType($type)
            || $this->isMapType($type)) {
            return 'NULL';
        }

        return $this->defaultValue($type);
    }

    private function closureType(IrClosure $closure): string
    {
        return 'CyClosureData_' . $closure->id;
    }

    private function closureFunctionName(IrClosure $closure): string
    {
        return 'cy_closure_' . $closure->id;
    }

    private function closureParamKind(IrClosure $closure): int
    {
        $parameter = $closure->params[0] ?? null;

        if ($parameter === null) {
            return 0;
        }

        return match ($parameter->type) {
            'int' => 1,
            'bool' => 2,
            'string' => 3,
            'float' => 4,
            default => 5,
        };
    }

    private function closureStructCode(IrClosure $closure): string
    {
        $type = $this->closureType($closure);
        $lines = ['typedef struct {', '    void *invoke;', '    int arity;', '    int param_kind;'];

        foreach ($closure->captures as $name => $captureType) {
            $pointer = isset($closure->capturesByRef[$name]) ? ' *' : '';
            $lines[] = '    ' . $this->cType($captureType) . $pointer . ' cap_'
                . $this->identifier($name) . ';';
        }

        $lines[] = '} ' . $type . ';';
        $lines[] = '';
        $lines[] = 'static void cy_closure_mark_' . $closure->id . '(void *object)';
        $lines[] = '{';
        $lines[] = '    ' . $type . ' *data = (' . $type . ' *) object;';
        $hasReference = false;

        foreach ($closure->captures as $name => $captureType) {
            if (isset($closure->capturesByRef[$name])) {
                $lines[] = '    cy_mark_pointer((void *) data->cap_'
                    . $this->identifier($name) . ');';
                $hasReference = true;
                continue;
            }

            if ($this->isGcReference($captureType)) {
                $lines[] = '    cy_mark_pointer((void *) data->cap_'
                    . $this->identifier($name) . ');';
                $hasReference = true;
            }
        }

        if (!$hasReference) {
            $lines[] = '    (void) data;';
        }

        $lines[] = '}';

        return implode("\n", $lines);
    }

    private function closurePrototype(IrClosure $closure): string
    {
        $params = ['void *env'];

        foreach ($closure->params as $param) {
            $params[] = $this->cType($param->type);
        }

        return 'static ' . $this->cType($closure->returnType) . ' '
            . $this->closureFunctionName($closure)
            . '(' . implode(', ', $params) . ');';
    }

    private function closureCode(IrClosure $closure): string
    {
        $type = $this->closureType($closure);
        $data = 'cy_data_' . $closure->id;
        $params = ['void *env'];

        foreach ($closure->params as $param) {
            $params[] = $this->cType($param->type) . ' ' . $this->parameterVariable($param->name);
        }

        $captures = [];
        $this->closureByRefCaptures = [];

        foreach ($closure->captures as $name => $_captureType) {
            $field = $data . '->cap_' . $this->identifier($name);

            if (isset($closure->capturesByRef[$name])) {
                $this->closureByRefCaptures[$name] = $field;
            } else {
                $captures[$name] = $field;
            }
        }

        $this->boxedVariables = $closure->function->boxedVariables;
        $this->byRefVariables = [];
        $this->closureCaptures = $captures;
        $this->currentReturnType = $closure->returnType;

        $lines = [
            'static ' . $this->cType($closure->returnType) . ' '
                . $this->closureFunctionName($closure)
                . '(' . implode(', ', $params) . ')',
            '{',
            '    ' . $type . ' *' . $data . ' = (' . $type . ' *) env;',
        ];
        $this->declarations($closure->function, $lines);
        $this->rootsCode($closure->function, 'closure_' . $closure->id, $lines);

        foreach ($closure->function->instructions as $instruction) {
            $lines[] = $this->instruction($instruction, '    ');
        }

        $this->closureCaptures = null;
        $this->closureByRefCaptures = [];
        $this->boxedVariables = [];
        $this->currentReturnType = null;
        $lines[] = '}';

        return implode("\n", $lines);
    }

    private function isGcReference(string $type): bool
    {
        $type = $this->unwrapNullableType($type);

        return $type === 'string'
            || $type === 'object'
            || $this->isListType($type)
            || $this->isMapType($type)
            || isset($this->classes[$type])
            || $this->isCallableType($type);
    }

    private function isCallableType(string $type): bool
    {
        return CallableType::is($type);
    }

    /** @return array<string, array<string, mixed>> */
    private function enumsWithInterfaces(): array
    {
        $enums = [];

        foreach ($this->enums as $name => $enum) {
            if (($enum['interfaces'] ?? []) !== []) {
                $enums[$name] = $enum;
            }
        }

        return $enums;
    }

    private function enumBoxStructsCode(): string
    {
        $lines = [];

        foreach ($this->enumsWithInterfaces() as $name => $_enum) {
            $lines[] = 'typedef struct {';
            $lines[] = '    CyObjectHeader header;';
            $lines[] = '    cy_int value;';
            $lines[] = '} CyEnumBox_' . $this->identifier($name) . ';';
            $lines[] = '';
        }

        return $lines === [] ? '' : rtrim(implode("\n", $lines));
    }

    private function enumImplementsInterface(string $enum, string $interface): bool
    {
        return isset($this->enums[$enum])
            && isset($this->classes[$interface])
            && $this->classes[$interface]->isInterface
            && in_array($interface, $this->enums[$enum]['interfaces'] ?? [], true);
    }

    private function enumAdapterCode(
        string $enumName,
        string $interfaceName,
        string $methodName,
    ): string {
        $interface = $this->classes[$interfaceName]
            ?? throw new CompilerException('interface absente pour l’enum : ' . $interfaceName);
        $method = $interface->methods[$methodName]
            ?? throw new CompilerException(
                'méthode d’interface absente : ' . $interfaceName . '::' . $methodName,
            );
        $box = '((CyEnumBox_' . $this->identifier($enumName) . ' *) cy_enum)->value';
        $params = ['void *cy_enum'];
        $arguments = [$box];

        foreach ($method->params as $paramName => $paramType) {
            $byRef = isset($method->byRefParams[$paramName]);
            $variable = 'p_' . $this->identifier($paramName);
            $params[] = $this->cType($paramType)
                . ($byRef ? ' *' : '')
                . ' ' . $variable;
            $arguments[] = $variable;
        }

        $returnType = $this->cType($method->returnType);
        $call = $this->methodFunctionName($enumName, $methodName)
            . '(' . implode(', ', $arguments) . ')';
        $lines = [
            'static ' . $returnType . ' cy_enum_adapter_'
                . $this->identifier($enumName) . '_'
                . $this->identifier($interfaceName) . '_'
                . $this->identifier($methodName)
                . '(' . implode(', ', $params) . ')',
            '{',
        ];

        if ($returnType === 'void') {
            $lines[] = '    ' . $call . ';';
        } else {
            $lines[] = '    return ' . $call . ';';
        }

        $lines[] = '}';

        return implode("\n", $lines);
    }

    private function enumInterfaceCode(): string
    {
        $lines = [];

        foreach ($this->enumsWithInterfaces() as $enumName => $enum) {
            $adapters = [];

            foreach ($enum['interfaces'] as $interfaceName) {
                $interface = $this->classes[$interfaceName]
                    ?? throw new CompilerException(
                        'interface absente pour l’enum : ' . $interfaceName,
                    );

                if (!$interface->isInterface) {
                    throw new CompilerException(
                        'un enum ne peut implémenter une classe : ' . $interfaceName,
                    );
                }

                $entries = [];

                foreach ($interface->vtable as $slot => [$owner, $methodName]) {
                    $adapter = 'cy_enum_adapter_' . $this->identifier($enumName)
                        . '_' . $this->identifier($interfaceName)
                        . '_' . $this->identifier($methodName);
                    $entries[$slot] = $adapter;
                    $lines[] = $this->enumAdapterCode(
                        $enumName,
                        $interfaceName,
                        $methodName,
                    );
                    $lines[] = '';
                }

                $count = count($interface->vtable);
                $lines[] = 'static const ' . $this->vtableType($interface)
                    . ' cy_enum_iface_' . $this->identifier($enumName)
                    . '_' . $this->identifier($interfaceName) . ' = {';
                $lines[] = '    {';

                if ($count === 0) {
                    $lines[] = '        NULL,';
                } else {
                    for ($slot = 0; $slot < $count; $slot++) {
                        $lines[] = '        (CyVTableSlot) '
                            . ($entries[$slot] ?? 'NULL') . ',';
                    }
                }

                $lines[] = '    },';
                $lines[] = '};';
                $lines[] = '';
            }

            $boxType = 'CyEnumBox_' . $this->identifier($enumName);
            $lines[] = 'static inline CyObjectHeader *cy_enum_box_'
                . $this->identifier($enumName) . '(cy_int value)';
            $lines[] = '{';
            $lines[] = '    ' . $boxType . ' *box = (' . $boxType
                . ' *) cy_object_new(sizeof(' . $boxType . '), NULL);';
            $lines[] = '    box->value = value;';
            $lines[] = '    box->header.cy_class_id = -1;';

            foreach ($enum['interfaces'] as $interfaceName) {
                $interface = $this->classes[$interfaceName];

                $lines[] = '    box->header.cy_ifaces['
                    . ($interface->interfaceId ?? 0) . '] = (void *) &cy_enum_iface_'
                    . $this->identifier($enumName) . '_'
                    . $this->identifier($interfaceName) . ';';
            }

            $lines[] = '    return (CyObjectHeader *) box;';
            $lines[] = '}';
            $lines[] = '';
        }

        return $lines === [] ? '' : rtrim(implode("\n", $lines));
    }

    private function vtableType(ClassInfo $class): string
    {
        return 'CyVTable_' . $this->identifier($class->name);
    }

    private function vtableCode(ClassInfo $class): string
    {
        $type = $this->vtableType($class);
        $count = count($class->vtable);
        $slots = max(1, $count);
        $lines = [
            'typedef struct {',
            '    CyVTableSlot slots[' . $slots . '];',
            '} ' . $type . ';',
        ];

        if ($class->isInterface) {
            return implode("\n", $lines);
        }

        $lines[] = '';
        $lines[] = 'static const ' . $type . ' cy_vtable_' . $this->identifier($class->name) . ' = {';

        if ($count === 0) {
            $lines[] = '    { NULL },';
        } else {
            $lines[] = '    {';

            foreach ($class->vtable as [$owner, $method]) {
                $lines[] = $owner === null
                    ? '        NULL,'
                    : '        (CyVTableSlot) ' . $this->methodFunctionName($owner, $method) . ',';
            }

            $lines[] = '    },';
        }

        $lines[] = '};';

        return implode("\n", $lines);
    }

    private function interfaceVtableCode(ClassInfo $class): string
    {
        $lines = [];

        foreach ($class->interfaceVtables as $interfaceName => $data) {
            $interface = $this->classes[$interfaceName] ?? null;

            if ($interface === null || $data['vtable'] === []) {
                continue;
            }

            $type = $this->vtableType($interface);
            $constant = 'cy_iface_' . $this->identifier($class->name)
                . '_' . $this->identifier($interfaceName);
            $lines[] = 'static const ' . $type . ' ' . $constant . ' = {';
            $lines[] = '    {';

            foreach ($data['vtable'] as [$owner, $method]) {
                $lines[] = $owner === null
                    ? '        NULL,'
                    : '        (CyVTableSlot) ' . $this->methodFunctionName($owner, $method) . ',';
            }

            $lines[] = '    },';
            $lines[] = '};';
            $lines[] = '';
        }

        return $lines === [] ? '' : rtrim(implode("\n", $lines));
    }

    private function prototype(IrFunction $function): string
    {
        $params = array_map(
            fn (IrParam $param): string => $this->parameterType($param),
            $function->params,
        );

        return 'static ' . $this->cType($function->returnType) . ' '
            . $this->functionName($function->name)
            . '(' . implode(', ', $params) . ');';
    }

    private function functionCode(IrFunction $function): string
    {
        $lines = [];
        $params = [];

        foreach ($function->params as $param) {
            $params[] = $this->parameterType($param) . ' '
                . $this->parameterVariable($param->name);
        }

        $lines[] = 'static ' . $this->cType($function->returnType) . ' '
            . $this->functionName($function->name)
            . '(' . implode(', ', $params) . ')';
        $lines[] = '{';
        $this->byRefVariables = $this->byRefParamMap($function);
        $this->boxedVariables = $function->boxedVariables;
        $this->closureCaptures = null;
        $this->closureByRefCaptures = [];
        $this->declarations($function, $lines);
        $this->rootsCode($function, $function->name, $lines);
        $this->currentReturnType = $function->returnType;

        foreach ($function->instructions as $instruction) {
            $lines[] = $this->instruction($instruction, '    ');
        }

        $this->currentReturnType = null;
        $this->boxedVariables = [];
        $this->byRefVariables = [];
        $lines[] = '}';

        return implode("\n", $lines);
    }

    private function mainCode(IrFunction $main): string
    {
        $lines = [
            'int main(int argc, char **argv)',
            '{',
            '    cy_cli_argc = argc;',
            '    cy_cli_argv = argv;',
            '    cy_runtime_init();',
        ];
        $staticInit = $this->staticInitCode();

        if ($staticInit !== '') {
            $lines[] = $staticInit;
        }

        $this->boxedVariables = $main->boxedVariables;
        $this->byRefVariables = [];
        $this->closureCaptures = null;
        $this->closureByRefCaptures = [];
        $this->declarations($main, $lines);
        $this->rootsCode($main, 'main', $lines);
        $this->currentReturnType = 'int';

        foreach ($main->instructions as $instruction) {
            $lines[] = $this->instruction($instruction, '    ');
        }

        $this->currentReturnType = null;
        $this->boxedVariables = [];
        $lines[] = '    return 0;';
        $lines[] = '}';

        return implode("\n", $lines);
    }

    /** @param list<string> $lines */
    private function declarations(IrFunction $function, array &$lines): void
    {
        foreach ($function->params as $param) {
            if (!isset($function->boxedVariables[$param->name])) {
                continue;
            }

            $type = $this->cType($param->type);
            $cell = $this->cellVariable($param->name);
            $lines[] = '    ' . $type . ' *' . $cell . ' = (' . $type . ' *) '
                . $this->cellAllocation($param->type) . ';';
            $lines[] = '    *' . $cell . ' = '
                . $this->parameterVariable($param->name) . ';';
        }

        foreach ($function->variables as $name => $type) {
            if (isset($function->boxedVariables[$name])) {
                $ctype = $this->cType($type);
                $cell = $this->cellVariable($name);
                $lines[] = '    ' . $ctype . ' *' . $cell . ' = (' . $ctype . ' *) '
                    . $this->cellAllocation($type) . ';';
                $lines[] = '    *' . $cell . ' = ' . $this->defaultValue($type) . ';';
                continue;
            }

            $lines[] = '    ' . $this->cType($type) . ' ' . $this->variable($name)
                . ' = ' . $this->defaultValue($type) . ';';
        }

        foreach ($function->temporaries as $id => $type) {
            $lines[] = '    ' . $this->cType($type) . ' t_' . $id
                . ' = ' . $this->defaultValue($type) . ';';
        }
    }

    private function cellAllocation(string $type): string
    {
        $ctype = $this->cType($type);

        if ($type === 'string') {
            return 'cy_object_new(sizeof(' . $ctype . '), cy_cell_mark_string)';
        }

        if ($this->isGcReference($type)) {
            return 'cy_object_new(sizeof(' . $ctype . '), cy_cell_mark_pointer)';
        }

        return 'cy_object_new(sizeof(' . $ctype . '), NULL)';
    }

    private function cellVariable(string $name): string
    {
        return 'vc_' . $this->identifier($name);
    }

    private function parameterVariable(string $name): string
    {
        return 'v_' . $this->identifier($name);
    }

    private function parameterType(IrParam $param): string
    {
        $type = $this->cType($param->type);

        return $param->byRef ? $type . ' *' : $type;
    }

    /** @return array<string, true> */
    private function byRefParamMap(IrFunction $function): array
    {
        $map = [];

        foreach ($function->params as $param) {
            if ($param->byRef) {
                $map[$param->name] = true;
            }
        }

        return $map;
    }

    private function isByRefParam(FunctionInfo $info, int $index): bool
    {
        $name = array_keys($info->params)[$index] ?? null;

        return $name !== null && isset($info->byRefParams[$name]);
    }

    private function argumentExpression(Operand $argument, string $type, bool $byRef): string
    {
        if (!$byRef) {
            return $this->valueExpression($argument, $type);
        }

        if (!$argument instanceof VariableOperand) {
            throw new CompilerException('argument par référence : variable attendue');
        }

        return '&' . $this->operand($argument);
    }

    /** @param list<string> $lines */
    private function rootsCode(IrFunction $function, string $id, array &$lines): void
    {
        $roots = [];

        foreach ($function->params as $param) {
            if (isset($function->boxedVariables[$param->name])) {
                $roots[] = ['CY_ROOT_OBJECT', '&' . $this->cellVariable($param->name)];
                continue;
            }

            $kind = $this->rootKind($param->type);

            if ($kind !== null) {
                $roots[] = [$kind, '&' . $this->variable($param->name)];
            }
        }

        foreach ($function->variables as $name => $type) {
            if (isset($function->boxedVariables[$name])) {
                $roots[] = ['CY_ROOT_OBJECT', '&' . $this->cellVariable($name)];
                continue;
            }

            $kind = $this->rootKind($type);

            if ($kind !== null) {
                $roots[] = [$kind, '&' . $this->variable($name)];
            }
        }

        foreach ($function->temporaries as $temporary => $type) {
            $kind = $this->rootKind($type);

            if ($kind !== null) {
                $roots[] = [$kind, '&t_' . $temporary];
            }
        }

        if ($roots === []) {
            return;
        }

        $suffix = $this->identifier($id);
        $rootsName = 'roots_' . $suffix;
        $frameName = 'frame_' . $suffix;
        $lines[] = '    CyRoot ' . $rootsName . '[' . count($roots) . '] = {';

        foreach ($roots as [$kind, $address]) {
            $lines[] = '        {' . $kind . ', (void *) ' . $address . '},';
        }

        $lines[] = '    };';
        $lines[] = '    CyRootFrame ' . $frameName
            . ' __attribute__((cleanup(cy_roots_pop_cleanup)));';
        $lines[] = '    cy_roots_push(&' . $frameName . ', ' . $rootsName
            . ', ' . count($roots) . ');';
    }

    private function rootKind(string $type): ?string
    {
        if ($this->isUnionType($type)) {
            return 'CY_ROOT_VALUE';
        }

        $type = $this->unwrapNullableType($type);

        if ($type === 'object') {
            return 'CY_ROOT_OBJECT';
        }

        if ($type === 'string') {
            return 'CY_ROOT_STRING';
        }

        if ($this->isCallableType($type)) {
            return 'CY_ROOT_OBJECT';
        }

        if (isset($this->classes[$type])) {
            return 'CY_ROOT_OBJECT';
        }

        if ($this->isMapType($type)) {
            return 'CY_ROOT_MAP';
        }

        if ($this->isListType($type)) {
            return 'CY_ROOT_ARRAY';
        }

        return null;
    }

    private function handlerWrappers(IrProgram $program): string
    {
        $handlers = $this->uiHandlers($program);
        $signatures = [];

        foreach ($program->functions as $function) {
            $signatures[$function->name] = count($function->params);
        }

        $sections = [];

        foreach ($handlers as $handler => $kinds) {
            $id = $this->identifier($handler);
            $passData = ($signatures[$handler] ?? 0) === 1;
            $call = $this->functionName($handler)
                . ($passData ? '((cy_int)(intptr_t) data)' : '()');
            $dataUse = $passData ? '' : "    (void) data;\n";
            $exceptionCheck = "    if (cy_exception_pending()) {\n"
                . "        fprintf(stderr, \"cyonima: exception non capturée dans un gestionnaire UI : %s\\n\", cy_exception_message());\n"
                . "        exit(1);\n"
                . "    }\n";

            if (isset($kinds['widget'])) {
                $sections[] = "static void cy_ui_widget_{$id}(GtkWidget *widget, gpointer data)\n"
                    . "{\n"
                    . "    (void) widget;\n"
                    . $dataUse
                    . "    {$call};\n"
                    . $exceptionCheck
                    . "}";
            }

            if (isset($kinds['timer'])) {
                $sections[] = "static gboolean cy_ui_timer_{$id}(gpointer data)\n"
                    . "{\n"
                    . $dataUse
                    . "    {$call};\n"
                    . $exceptionCheck
                    . "    return G_SOURCE_REMOVE;\n"
                    . "}";
            }
        }

        return $sections === [] ? '' : implode("\n\n", $sections);
    }

    /** @return array<string, array{widget?: bool, timer?: bool}> */
    private function uiHandlers(IrProgram $program): array
    {
        $handlers = [];

        foreach ($this->allFunctions($program) as $function) {
            foreach ($function->instructions as $instruction) {
                if (!$instruction instanceof CallInstruction
                    || !in_array($instruction->name, ['ui_on_click', 'ui_on_activate', 'ui_after'], true)) {
                    continue;
                }

                $handler = $this->constantString($instruction->arguments[1] ?? null);

                if ($handler === null) {
                    continue;
                }

                $kind = $instruction->name === 'ui_after' ? 'timer' : 'widget';
                $handlers[$handler][$kind] = true;
            }
        }

        return $handlers;
    }

    private function constantString(?Operand $operand): ?string
    {
        if ($operand instanceof ConstantOperand
            && $operand->type === 'string'
            && is_string($operand->value)) {
            return $operand->value;
        }

        return null;
    }

    private function instruction(Instruction $instruction, string $indent): string
    {
        if ($instruction instanceof AssignInstruction) {
            if ($this->isMapType($instruction->value->type)) {
                $value = 'cy_map_copy(' . $this->operand($instruction->value) . ')';
            } elseif ($this->isListType($instruction->value->type)) {
                $value = 'cy_array_copy(' . $this->operand($instruction->value) . ')';
            } else {
                $value = $this->castOperand($instruction->value, $instruction->target->type);
            }

            return $indent . $this->operand($instruction->target) . ' = ' . $value . ';';
        }

        if ($instruction instanceof ArrayInstruction) {
            $lines = [];

            if ($instruction->elementType !== null) {
                foreach ($instruction->elements as $element) {
                    $lines[] = 'cy_array_push_'
                        . $this->arrayElementSuffix($instruction->elementType)
                        . '(' . $this->operand($instruction->result) . ', '
                        . $this->castOperand($element, $instruction->elementType) . ');';
                }
            }

            if ($lines === []) {
                return $indent . '/* tableau vide */';
            }

            return $indent . implode("\n" . $indent, $lines);
        }

        if ($instruction instanceof IndexInstruction) {
            return $indent . $this->operand($instruction->result)
                . ' = cy_array_get_' . $this->arrayElementSuffix($instruction->elementType)
                . '(' . $this->operand($instruction->array) . ', '
                . $this->operand($instruction->index) . ');';
        }

        if ($instruction instanceof AppendInstruction) {
            return $indent . 'cy_array_push_'
                . $this->arrayElementSuffix($instruction->elementType)
                . '(' . $this->operand($instruction->array) . ', '
                . $this->castOperand($instruction->value, $instruction->elementType) . ');';
        }

        if ($instruction instanceof SetIndexInstruction) {
            return $indent . 'cy_array_set_'
                . $this->arrayElementSuffix($instruction->elementType)
                . '(' . $this->operand($instruction->array) . ', '
                . $this->operand($instruction->index) . ', '
                . $this->castOperand($instruction->value, $instruction->elementType) . ');';
        }

        if ($instruction instanceof MapInstruction) {
            $lines = [];
            $keyKind = $this->mapKeyType((string) $instruction->result->type);

            foreach ($instruction->entries as [$key, $value]) {
                $suffix = $this->arrayElementSuffix($instruction->valueType);
                $lines[] = ($suffix === 'value'
                        ? 'cy_map_set_value_' . $keyKind
                        : 'cy_map_set_' . $keyKind . '_' . $suffix)
                    . '(' . $this->operand($instruction->result) . ', '
                    . $this->operand($key) . ', '
                    . $this->castOperand($value, $instruction->valueType) . ');';
            }

            if ($lines === []) {
                return $indent . '/* tableau associatif vide */';
            }

            return $indent . implode("\n" . $indent, $lines);
        }

        if ($instruction instanceof MapIndexInstruction) {
            return $indent . $this->operand($instruction->result)
                . ' = cy_map_get_' . $this->mapKeyType((string) $instruction->map->type) . '_'
                . $this->arrayElementSuffix($instruction->valueType)
                . '(' . $this->operand($instruction->map) . ', '
                . $this->operand($instruction->key) . ');';
        }

        if ($instruction instanceof SetMapIndexInstruction) {
            return $indent . 'cy_map_set_'
                . $this->mapKeyType((string) $instruction->map->type) . '_'
                . $this->arrayElementSuffix($instruction->valueType)
                . '(' . $this->operand($instruction->map) . ', '
                . $this->operand($instruction->key) . ', '
                . $this->castOperand($instruction->value, $instruction->valueType) . ');';
        }

        if ($instruction instanceof MapKeyInstruction) {
            return $indent . $this->operand($instruction->result)
                . ' = cy_map_key_' . $this->mapKeyType((string) $instruction->map->type)
                . '(' . $this->operand($instruction->map) . ', '
                . $this->operand($instruction->index) . ');';
        }

        if ($instruction instanceof MapValueInstruction) {
            return $indent . $this->operand($instruction->result)
                . ' = cy_map_value_'
                . $this->arrayElementSuffix($instruction->valueType)
                . '(' . $this->operand($instruction->map) . ', '
                . $this->operand($instruction->index) . ');';
        }

        if ($instruction instanceof BinaryInstruction) {
            return $indent . $this->operand($instruction->result)
                . ' = ' . $this->binaryExpression($instruction) . ';';
        }

        if ($instruction instanceof UnaryInstruction) {
            $operand = $this->operand($instruction->operand);
            $expression = $instruction->operator === '!'
                ? '(!(' . $operand . '))'
                : '(' . $instruction->operator . '(' . $operand . '))';

            return $indent . $this->operand($instruction->result) . ' = ' . $expression . ';';
        }

        if ($instruction instanceof CallInstruction) {
            $call = $this->callExpression($instruction);

            if ($instruction->result === null) {
                return $indent . $call . ';';
            }

            return $indent . $this->operand($instruction->result) . ' = ' . $call . ';';
        }

        if ($instruction instanceof EchoInstruction) {
            return $indent . $this->echoExpression($instruction->value) . ';';
        }

        if ($instruction instanceof ReturnInstruction) {
            if ($instruction->value === null) {
                return $indent . 'return;';
            }

            $value = $this->currentReturnType !== null
                ? $this->valueExpression($instruction->value, $this->currentReturnType)
                : $this->operand($instruction->value);

            return $indent . 'return ' . $value . ';';
        }

        if ($instruction instanceof GcInstruction) {
            return $indent . 'cy_gc_maybe_collect();';
        }

        if ($instruction instanceof ThrowInstruction) {
            return $indent . 'cy_throw_exception(' . $this->operand($instruction->value) . ');';
        }

        if ($instruction instanceof ThrowObjectInstruction) {
            $class = $this->unwrapNullableType($instruction->object->type);

            if (!isset($this->classIds[$class])) {
                throw new CompilerException('classe d’exception absente : ' . $class);
            }

            $object = $this->operand($instruction->object);

            return $indent . 'cy_throw_object((void *) ' . $object
                . ', ((CyObjectHeader *) ' . $object . ')->cy_class_id'
                . ', ' . $this->operand($instruction->message) . ');';
        }

        if ($instruction instanceof ExceptionMatchInstruction) {
            if ($instruction->classType === null) {
                return $indent . $this->operand($instruction->result)
                    . ' = !cy_exception_is_object();';
            }

            if ($instruction->interface) {
                $id = $instruction->interfaceId
                    ?? throw new CompilerException(
                        'interface de catch sans identifiant : ' . $instruction->classType,
                    );

                return $indent . $this->operand($instruction->result)
                    . ' = cy_exception_is_object() && ((CyObjectHeader *) '
                    . 'cy_exception_object())->cy_ifaces[' . $id . '] != NULL;';
            }

            if (!isset($this->classIds[$instruction->classType])) {
                throw new CompilerException(
                    'classe de catch absente : ' . $instruction->classType,
                );
            }

            return $indent . $this->operand($instruction->result)
                . ' = cy_exception_is_object() && cy_exception_matches(CY_CLASS_'
                . $this->identifier($instruction->classType) . ');';
        }

        if ($instruction instanceof CaptureExceptionObjectInstruction) {
            return $indent . $this->operand($instruction->result)
                . ' = (' . $this->cType($instruction->result->type)
                . ') cy_exception_capture_object();';
        }

        if ($instruction instanceof SuspendExceptionInstruction) {
            return $indent . 'cy_exception_suspend();';
        }

        if ($instruction instanceof ResumeExceptionInstruction) {
            return $indent . 'cy_exception_resume();';
        }

        if ($instruction instanceof ClosureCreateInstruction) {
            $closure = $instruction->closure;
            $type = $this->closureType($closure);
            $data = 'cy_data_' . $closure->id;
            $lines = [
                $type . ' *' . $data . ' = (' . $type . ' *) cy_object_new(sizeof('
                    . $type . '), cy_closure_mark_' . $closure->id . ');',
                $data . '->invoke = (void *) ' . $this->closureFunctionName($closure) . ';',
                $data . '->arity = ' . count($closure->params) . ';',
                $data . '->param_kind = ' . $this->closureParamKind($closure) . ';',
            ];
            $captureNames = array_keys($closure->captures);

            foreach ($captureNames as $index => $name) {
                $captureType = $closure->captures[$name];
                $capture = $instruction->captures[$index] ?? throw new CompilerException(
                    'capture de closure manquante : ' . $name,
                );

                if (isset($closure->capturesByRef[$name])) {
                    $value = $this->operand($capture);
                } elseif ($this->isMapType($captureType)) {
                    $value = 'cy_map_copy(' . $this->operand($capture) . ')';
                } elseif ($this->isListType($captureType)) {
                    $value = 'cy_array_copy(' . $this->operand($capture) . ')';
                } else {
                    $value = $this->castOperand($capture, $captureType);
                }

                $lines[] = $data . '->cap_' . $this->identifier($name) . ' = ' . $value . ';';
            }

            $lines[] = $this->operand($instruction->result) . ' = (CyClosure *) ' . $data . ';';

            return $indent . implode("\n" . $indent, $lines);
        }

        if ($instruction instanceof ClosureCallInstruction) {
            $parameters = ['void *'];

            foreach ($instruction->parameterTypes as $parameterType) {
                $parameters[] = $this->cType($parameterType);
            }

            $arguments = [];

            foreach ($instruction->arguments as $index => $argument) {
                $arguments[] = $this->valueExpression(
                    $argument,
                    $instruction->parameterTypes[$index] ?? $argument->type,
                );
            }
            $closure = $this->operand($instruction->closure);
            $call = '((' . $this->cType($instruction->returnType) . ' (*)('
                . implode(', ', $parameters) . ')) '
                . $closure . '->invoke)('
                . $closure
                . ($arguments === [] ? '' : ', ' . implode(', ', $arguments))
                . ')';
            $statement = $instruction->result === null
                ? $call . ';'
                : $this->operand($instruction->result) . ' = ' . $call . ';';

            if ($this->isNullableType($instruction->closure->type)) {
                return $indent . 'if (' . $closure . ' == NULL) { cy_throw_exception("appel d’une closure null"); } else { '
                    . $statement . ' }';
            }

            return $indent . $statement;
        }

        if ($instruction instanceof ParentCallInstruction) {
            $arguments = [];
            $methodInfo = $this->classes[$instruction->className]->methods[$instruction->method]
                ?? null;

            foreach ($instruction->arguments as $index => $argument) {
                $arguments[] = $this->argumentExpression(
                    $argument,
                    $instruction->parameterTypes[$index] ?? $argument->type,
                    $methodInfo !== null && $this->isByRefParam($methodInfo, $index),
                );
            }

            $function = $this->methodFunctionName(
                $instruction->className,
                $instruction->method,
            );

            if ($instruction->isStatic) {
                $call = $function . '(' . implode(', ', $arguments) . ');';

                if ($instruction->result === null) {
                    return $indent . $call;
                }

                return $indent . $this->operand($instruction->result) . ' = ' . $call;
            }

            $object = $this->castOperand($instruction->object, $instruction->className);
            $call = $function
                . '(' . $object
                . ($arguments === [] ? '' : ', ' . implode(', ', $arguments))
                . ');';

            if ($instruction->result === null) {
                return $indent . $call;
            }

            return $indent . $this->operand($instruction->result) . ' = ' . $call;
        }

        if ($instruction instanceof CloneInstruction) {
            $class = $this->classes[$instruction->className]
                ?? throw new CompilerException(
                    'classe absente du backend : ' . $instruction->className,
                );
            $type = $this->classType($class->name);
            $result = $this->operand($instruction->result);
            $source = $this->operand($instruction->value);

            return $indent . $result . ' = (' . $type
                . ' *) cy_object_new(sizeof(' . $type . '), cy_obj_mark_'
                . $this->identifier($class->name) . ");\n"
                . $indent . 'memcpy(' . $result . ', (void *) ' . $source
                . ', sizeof(' . $type . '));';
        }

        if ($instruction instanceof NewInstruction) {
            $class = $this->classes[$instruction->className]
                ?? throw new CompilerException(
                    'classe absente du backend : ' . $instruction->className,
                );
            $type = $this->classType($class->name);
            $result = $this->operand($instruction->result);
            $lines = [
                $result . ' = (' . $type . ' *) cy_object_new(sizeof(' . $type . '), '
                    . 'cy_obj_mark_' . $this->identifier($class->name) . ');',
                $result . '->header.cy_vtable = (void *) &cy_vtable_'
                    . $this->identifier($class->name) . ';',
                $result . '->header.cy_class_id = CY_CLASS_'
                    . $this->identifier($class->name) . ';',
            ];

            foreach ($class->interfaceVtables as $interfaceName => $data) {
                if ($data['vtable'] === []) {
                    continue;
                }

                $lines[] = $result . '->header.cy_ifaces[' . $data['id'] . '] = (void *) &cy_iface_'
                    . $this->identifier($class->name) . '_'
                    . $this->identifier($interfaceName) . ';';
            }

            foreach ($class->properties as $name => $propertyType) {
                $default = $class->propertyDefaults[$name] ?? null;

                if ($default !== null) {
                    $lines[] = $result . '->' . $this->property($name) . ' = '
                        . $this->propertyDefaultValue(
                            $propertyType,
                            $default['type'],
                            $default['value'],
                        ) . ';';
                    continue;
                }

                if ($propertyType === 'string') {
                    $lines[] = $result . '->' . $this->property($name) . ' = "";';
                } elseif ($this->isListType($propertyType)) {
                    $lines[] = $result . '->' . $this->property($name)
                        . ' = cy_array_new();';
                } elseif ($this->isMapType($propertyType)) {
                    $lines[] = $result . '->' . $this->property($name)
                        . ' = cy_map_new();';
                }
            }

            if ($class->constructor !== null) {
                $constructor = $class->methods[$class->constructor];
                $parameters = array_values($constructor->params);
                $arguments = [];

                foreach ($instruction->arguments as $index => $argument) {
                    $arguments[] = $this->argumentExpression(
                        $argument,
                        $parameters[$index] ?? $argument->type,
                        $this->isByRefParam($constructor, $index),
                    );
                }

                $owner = $class->constructorClass ?? $class->name;
                $lines[] = $this->methodFunctionName($owner, $class->constructor)
                    . '((' . $this->classType($owner) . ' *) ' . $result
                    . ($arguments === [] ? '' : ', ' . implode(', ', $arguments))
                    . ');';
            }

            return $indent . implode("\n" . $indent, $lines);
        }

        if ($instruction instanceof EnumNameInstruction) {
            if (!isset($this->enums[$instruction->enumType])) {
                throw new CompilerException(
                    'enum absent du backend : ' . $instruction->enumType,
                );
            }

            return $indent . $this->operand($instruction->result)
                . ' = cy_enum_name_' . $this->identifier($instruction->enumType)
                . '(' . $this->operand($instruction->value) . ');';
        }

        if ($instruction instanceof EnumValueInstruction) {
            return $indent . $this->operand($instruction->result)
                . ' = cy_enum_value_' . $this->identifier($instruction->enumType)
                . '(' . $this->operand($instruction->value) . ');';
        }

        if ($instruction instanceof EnumFromInstruction) {
            $function = $instruction->tryFrom ? 'try_from' : 'from';

            return $indent . $this->operand($instruction->result)
                . ' = cy_enum_' . $function . '_' . $this->identifier($instruction->enumType)
                . '(' . $this->operand($instruction->value) . ');';
        }

        if ($instruction instanceof PropertyGetInstruction) {
            $object = $this->objectExpression($instruction->object);
            $access = $object . '->' . $this->property($instruction->property);
            $objectClass = $this->unwrapNullableType($instruction->object->type);
            $propertyType = isset($this->classes[$objectClass])
                ? ($this->classes[$objectClass]->properties[$instruction->property] ?? null)
                : null;

            if ($this->isNullableScalarType($instruction->result->type)
                && $propertyType !== null
                && !$this->isNullableScalarType($propertyType)) {
                $access = $this->nullableScalarWrap(
                    $this->unwrapNullableType($instruction->result->type),
                    $access,
                );
            }

            if ($this->isNullableType($instruction->object->type)) {
                return $indent . 'if (' . $object . ' == NULL) { cy_throw_exception("accès à une propriété sur null"); } else { '
                    . $this->operand($instruction->result) . ' = ' . $access . '; }';
            }

            return $indent . $this->operand($instruction->result)
                . ' = ' . $access . ';';
        }

        if ($instruction instanceof PropertySetInstruction) {
            $propertyType = null;

            $objectClass = $this->unwrapNullableType($instruction->object->type);

            if (isset($this->classes[$objectClass])) {
                $propertyType = $this->classes[$objectClass]
                    ->properties[$instruction->property] ?? null;
            }

            $value = $propertyType !== null
                ? $this->valueExpression($instruction->value, $propertyType)
                : $this->operand($instruction->value);
            $object = $this->objectExpression($instruction->object);
            $access = $object . '->' . $this->property($instruction->property)
                . ' = ' . $value;

            if ($this->isNullableType($instruction->object->type)) {
                return $indent . 'if (' . $object . ' == NULL) { cy_throw_exception("affectation de propriété sur null"); } else { '
                    . $access . '; }';
            }

            return $indent . $access . ';';
        }

        if ($instruction instanceof StaticPropertyGetInstruction) {
            return $indent . $this->operand($instruction->result)
                . ' = ' . $this->staticPropertyName(
                    $instruction->className,
                    $instruction->property,
                ) . ';';
        }

        if ($instruction instanceof StaticPropertySetInstruction) {
            $value = $this->valueExpression($instruction->value, $instruction->propertyType);

            return $indent . $this->staticPropertyName(
                $instruction->className,
                $instruction->property,
            ) . ' = ' . $value . ';';
        }

        if ($instruction instanceof StaticCallInstruction) {
            $arguments = [];
            $methodInfo = $this->classes[$instruction->className]->methods[$instruction->method]
                ?? null;

            foreach ($instruction->arguments as $index => $argument) {
                $arguments[] = $this->argumentExpression(
                    $argument,
                    $instruction->parameterTypes[$index] ?? $argument->type,
                    $methodInfo !== null && $this->isByRefParam($methodInfo, $index),
                );
            }

            $call = $this->methodFunctionName($instruction->className, $instruction->method)
                . '(' . implode(', ', $arguments) . ');';

            if ($instruction->result === null) {
                return $indent . $call;
            }

            return $indent . $this->operand($instruction->result) . ' = ' . $call;
        }

        if ($instruction instanceof MethodCallInstruction) {
            $class = $this->classes[$instruction->className]
                ?? throw new CompilerException(
                    'classe absente du backend : ' . $instruction->className,
                );
            $method = $class->methods[$instruction->method]
                ?? throw new CompilerException(
                    'méthode absente du backend : ' . $instruction->className . '::' . $instruction->method,
                );
            $slot = $class->vtableSlots[$instruction->method]
                ?? throw new CompilerException(
                    'slot absent pour ' . $instruction->className . '::' . $instruction->method,
                );
            $parameters = ['void *'];
            $arguments = [];
            $parameterTypes = array_values($method->params);

            foreach ($parameterTypes as $index => $parameterType) {
                $parameters[] = $this->cType($parameterType)
                    . ($this->isByRefParam($method, $index) ? ' *' : '');
                $arguments[] = $this->argumentExpression(
                    $instruction->arguments[$index],
                    $parameterType,
                    $this->isByRefParam($method, $index),
                );
            }

            $object = $this->objectExpression($instruction->object);

            if ($class->isInterface) {
                $vtable = '((CyVTable_' . $this->identifier($class->name) . ' *) '
                    . '((CyObjectHeader *) ' . $object . ')->cy_ifaces['
                    . ($class->interfaceId ?? 0) . '])';
            } else {
                $vtable = '((CyVTable_' . $this->identifier($class->name) . ' *) '
                    . $object . '->header.cy_vtable)';
            }

            $call = '((' . $this->cType($method->returnType) . ' (*)('
                . implode(', ', $parameters) . ')) ' . $vtable . '->slots['
                . $slot . '])(' . $object
                . ($arguments === [] ? '' : ', ' . implode(', ', $arguments))
                . ')';

            if ($instruction->result !== null
                && $this->isNullableScalarType($instruction->result->type)
                && !$this->isNullableScalarType($method->returnType)) {
                $call = $this->nullableScalarWrap(
                    $this->unwrapNullableType($instruction->result->type),
                    $call,
                );
            }

            $statement = $instruction->result === null
                ? $call . ';'
                : $this->operand($instruction->result) . ' = ' . $call . ';';

            if ($this->isNullableType($instruction->object->type)) {
                return $indent . 'if (' . $object . ' == NULL) { cy_throw_exception("appel de méthode sur null"); } else { '
                    . $statement . ' }';
            }

            return $indent . $statement;
        }

        if ($instruction instanceof ExceptionCheckInstruction) {
            return $indent . 'if (cy_exception_pending()) goto ' . $instruction->label . ';';
        }

        if ($instruction instanceof CaptureExceptionInstruction) {
            return $indent . $this->operand($instruction->result) . ' = cy_exception_capture();';
        }

        if ($instruction instanceof UncaughtExceptionInstruction) {
            return $indent
                . 'fprintf(stderr, "cyonima: exception non capturée : %s\\n", cy_exception_message());'
                . "\n" . $indent . 'return 1;';
        }

        if ($instruction instanceof LabelInstruction) {
            return $instruction->label . ':;';
        }

        if ($instruction instanceof JumpInstruction) {
            return $indent . 'goto ' . $instruction->label . ';';
        }

        if ($instruction instanceof JumpIfFalseInstruction) {
            return $indent . 'if (!(' . $this->operand($instruction->condition) . ')) goto '
                . $instruction->label . ';';
        }

        if ($instruction instanceof JumpIfTrueInstruction) {
            return $indent . 'if (' . $this->operand($instruction->condition) . ') goto '
                . $instruction->label . ';';
        }

        if ($instruction instanceof JumpIfNullInstruction) {
            $value = $this->operand($instruction->value);

            if ($this->isUnionType($instruction->value->type)) {
                return $indent . 'if ((' . $value . ').type == CY_VALUE_NULL) goto '
                    . $instruction->label . ';';
            }

            if ($this->isNullableScalarType($instruction->value->type)) {
                return $indent . 'if (!(' . $value . ').has) goto '
                    . $instruction->label . ';';
            }

            return $indent . 'if ((' . $value . ') == NULL) goto '
                . $instruction->label . ';';
        }

        if ($instruction instanceof UnwrapNullableInstruction) {
            $value = $this->operand($instruction->value);
            $target = $this->operand($instruction->target);

            if ($this->isNullableScalarType($instruction->value->type)) {
                return $indent . $target . ' = (' . $value . ').value;';
            }

            return $indent . $target . ' = ' . $value . ';';
        }

        if ($instruction instanceof UnionGetInstruction) {
            $value = $this->operand($instruction->value);
            $target = $this->operand($instruction->result);

            return $indent . $target . ' = '
                . $this->unionExtractExpression($value, $instruction->memberType) . ';';
        }

        if ($instruction instanceof HasIndexInstruction) {
            $call = $instruction->map
                ? 'cy_map_has_' . $this->mapKeyType((string) $instruction->collection->type)
                    . '(' . $this->operand($instruction->collection) . ', '
                    . $this->operand($instruction->key) . ')'
                : 'cy_array_has_int(' . $this->operand($instruction->collection) . ', '
                    . $this->operand($instruction->key) . ')';

            return $indent . $this->operand($instruction->result) . ' = ' . $call . ';';
        }

        if ($instruction instanceof InstanceofInstruction) {
            $value = $this->operand($instruction->value);
            $nullable = $this->isNullableType($instruction->value->type);
            $union = $this->isUnionType($instruction->value->type);
            $object = $union
                ? '(CyObjectHeader *) (' . $value . ').as.object'
                : '(CyObjectHeader *) ' . $value;

            if ($instruction->interface) {
                $id = $instruction->interfaceId
                    ?? throw new CompilerException(
                        'interface instanceof sans identifiant : ' . $instruction->className,
                    );
                $test = '((' . $object . ')->cy_ifaces['
                    . $id . '] != NULL)';
            } else {
                $test = 'cy_class_is_a((' . $object . ')->cy_class_id, CY_CLASS_'
                    . $this->identifier($instruction->className) . ')';
            }

            if ($union) {
                $test = '(' . $value . ').type == CY_VALUE_OBJECT && ' . $test;
            }

            if ($nullable) {
                $test = $value . ' != NULL && (' . $test . ')';
            }

            return $indent . $this->operand($instruction->result) . ' = (' . $test . ');';
        }

        throw new CompilerException('instruction IR non supportée par le backend C');
    }

    private function binaryExpression(BinaryInstruction $instruction): string
    {
        $left = $this->operand($instruction->left);
        $right = $this->operand($instruction->right);
        $leftType = $this->unwrapNullableType($instruction->left->type);
        $rightType = $this->unwrapNullableType($instruction->right->type);
        $equality = in_array($instruction->operator, ['==', '!=', '===', '!=='], true);
        $leftNullableScalar = $this->isNullableScalarType($instruction->left->type);
        $rightNullableScalar = $this->isNullableScalarType($instruction->right->type);

        if ($equality
            && ($instruction->left->type === 'null' || $instruction->right->type === 'null')) {
            $value = $instruction->left->type === 'null' ? $right : $left;
            $valueType = $instruction->left->type === 'null'
                ? $instruction->right->type
                : $instruction->left->type;
            $equal = $instruction->operator === '==' || $instruction->operator === '===';
            $operator = $equal ? '==' : '!=';

            if ($this->isUnionType($valueType)) {
                return '(' . $value . '.type ' . $operator . ' CY_VALUE_NULL)';
            }

            if ($this->isNullableScalarType($valueType)) {
                return '(' . $value . '.has ' . $operator . ' false)';
            }

            return '(' . $value . ' ' . $operator . ' NULL)';
        }

        if ($equality && ($leftNullableScalar || $rightNullableScalar)) {
            $equal = $instruction->operator === '==' || $instruction->operator === '===';

            if ($leftNullableScalar && $rightNullableScalar) {
                $expression = '((' . $left . '.has == ' . $right . '.has) && (!'
                    . $left . '.has || ' . $left . '.value == ' . $right . '.value))';
            } elseif ($leftNullableScalar) {
                $expression = '(' . $left . '.has && ' . $left . '.value == ' . $right . ')';
            } else {
                $expression = '(' . $right . '.has && ' . $right . '.value == ' . $left . ')';
            }

            return $equal ? $expression : '(!' . $expression . ')';
        }

        if ($equality && ($leftType === 'string' || $rightType === 'string')) {
            $nullSafe = $this->isNullableType($instruction->left->type)
                || $this->isNullableType($instruction->right->type);
            $equal = $instruction->operator === '==' || $instruction->operator === '===';
            $expression = $nullSafe
                ? '(' . $left . ' == NULL || ' . $right . ' == NULL'
                    . ' ? ' . $left . ' == ' . $right
                    . ' : strcmp(' . $left . ', ' . $right . ') == 0)'
                : '(strcmp(' . $left . ', ' . $right . ') == 0)';

            return $equal ? $expression : '(!' . $expression . ')';
        }

        return match ($instruction->operator) {
            '.' => 'cy_string_concat('
                . $this->toString($instruction->left) . ', '
                . $this->toString($instruction->right) . ')',
            '/' => '((cy_float) (' . $left . ')) / ((cy_float) (' . $right . '))',
            '==', '!=' => $instruction->left->type === 'string'
                ? '(strcmp(' . $left . ', ' . $right . ') '
                    . ($instruction->operator === '==' ? '==' : '!=') . ' 0)'
                : '(' . $left . ' ' . $instruction->operator . ' ' . $right . ')',
            '===', '!==' => $instruction->left->type === 'string'
                ? '(strcmp(' . $left . ', ' . $right . ') '
                    . ($instruction->operator === '===' ? '==' : '!=') . ' 0)'
                : '(' . $left . ' ' . ($instruction->operator === '===' ? '==' : '!=')
                    . ' ' . $right . ')',
            default => '(' . $left . ' ' . $instruction->operator . ' ' . $right . ')',
        };
    }

    private function callExpression(CallInstruction $instruction): string
    {
        $arguments = array_map(fn (Operand $argument): string => $this->operand($argument), $instruction->arguments);

        if ($instruction->parameterTypes !== null) {
            $arguments = [];

            foreach ($instruction->arguments as $index => $argument) {
                $arguments[] = $this->argumentExpression(
                    $argument,
                    $instruction->parameterTypes[$index] ?? $argument->type,
                    $instruction->parameterByRef[$index] ?? false,
                );
            }
        }

        $data = isset($arguments[2])
            ? '(gpointer)(intptr_t)(' . $arguments[2] . ')'
            : 'NULL';

        return match ($instruction->name) {
            'strlen' => '((cy_int) strlen(' . ($arguments[0] ?? '""') . '))',
            'str_starts_with' => 'cy_str_starts_with('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '""') . ')',
            'str_contains' => 'cy_str_contains('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '""') . ')',
            'str_ends_with' => 'cy_str_ends_with('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '""') . ')',
            'str_repeat' => 'cy_str_repeat('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '0') . ')',
            'array_keys' => $this->isMapType((string) ($instruction->arguments[0]->type ?? ''))
                ? 'cy_map_keys(' . ($arguments[0] ?? 'NULL') . ')'
                : 'cy_array_keys(' . ($arguments[0] ?? 'NULL') . ')',
            'array_values' => $this->isMapType((string) ($instruction->arguments[0]->type ?? ''))
                ? 'cy_map_values(' . ($arguments[0] ?? 'NULL') . ')'
                : 'cy_array_values(' . ($arguments[0] ?? 'NULL') . ')',
            'in_array' => $this->isMapType((string) ($instruction->arguments[1]->type ?? ''))
                ? 'cy_map_contains_value(' . ($arguments[1] ?? 'NULL') . ', '
                    . $this->inArrayNeedle($instruction->arguments[0]) . ')'
                : 'cy_array_contains_value(' . ($arguments[1] ?? 'NULL') . ', '
                    . $this->inArrayNeedle($instruction->arguments[0]) . ')',
            'trim' => 'cy_str_trim(' . ($arguments[0] ?? '""') . ')',
            'is_numeric' => 'cy_is_numeric(' . ($arguments[0] ?? '""') . ')',
            'is_integer' => 'cy_is_integer(' . ($arguments[0] ?? '""') . ')',
            'is_int' => $this->typeCheckExpression(
                $instruction->arguments[0],
                'int',
            ),
            'is_string' => $this->typeCheckExpression(
                $instruction->arguments[0],
                'string',
            ),
            'is_float' => $this->typeCheckExpression(
                $instruction->arguments[0],
                'float',
            ),
            'is_bool' => $this->typeCheckExpression(
                $instruction->arguments[0],
                'bool',
            ),
            'is_object' => $this->typeCheckExpression(
                $instruction->arguments[0],
                'object',
            ),
            'is_null' => $this->typeCheckExpression(
                $instruction->arguments[0],
                'null',
            ),
            'substr' => 'cy_substr('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '0') . ')',
            'substr_len' => 'cy_substr_len('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '0')
                . ', ' . ($arguments[2] ?? '0') . ')',
            'explode' => 'cy_explode('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '""') . ')',
            'implode' => 'cy_implode('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? 'NULL') . ')',
            'strpos' => 'cy_strpos('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '""') . ')',
            'mb_strlen' => 'cy_mb_strlen(' . ($arguments[0] ?? '""') . ')',
            'mb_substr' => 'cy_mb_substr('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '0') . ', '
                . ($arguments[2] ?? 'CY_MB_SUBSTR_REST') . ')',
            'mb_strtolower' => 'cy_mb_strtolower(' . ($arguments[0] ?? '""') . ')',
            'mb_strtoupper' => 'cy_mb_strtoupper(' . ($arguments[0] ?? '""') . ')',
            'mb_strpos' => 'cy_mb_strpos('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '""') . ', '
                . ($arguments[2] ?? '0') . ')',
            'mb_check_encoding' => 'cy_mb_check_encoding(' . ($arguments[0] ?? '""') . ')',
            'mb_str_split' => 'cy_mb_str_split('
                . ($arguments[0] ?? '""') . ', ' . ($arguments[1] ?? '1') . ')',
            'stderr_write' => 'cy_cli_error(' . ($arguments[0] ?? '""') . ')',
            'cli_args' => 'cy_cli_args()',
            'intval' => $this->conversion('cy_int_from_', $instruction->arguments[0] ?? null),
            'floatval' => $this->conversion('cy_float_from_', $instruction->arguments[0] ?? null),
            'strval' => $this->conversion('cy_string_from_', $instruction->arguments[0] ?? null),
            'abs' => $this->absolute($instruction->arguments[0] ?? null),
            'count' => $this->isMapType($instruction->arguments[0]->type ?? '')
                ? 'cy_map_count(' . ($arguments[0] ?? 'NULL') . ')'
                : 'cy_array_count(' . ($arguments[0] ?? 'NULL') . ')',
            'json_encode' => $this->jsonEncodeExpression($instruction->arguments[0] ?? null),
            'ui_init' => 'cy_ui_init(' . ($arguments[0] ?? '""') . ')',
            'ui_window' => 'cy_ui_window(' . implode(', ', $arguments) . ')',
            'ui_box' => 'cy_ui_box(' . implode(', ', $arguments) . ')',
            'ui_label' => 'cy_ui_label(' . ($arguments[0] ?? '""') . ')',
            'ui_button' => 'cy_ui_button(' . ($arguments[0] ?? '""') . ')',
            'ui_entry' => 'cy_ui_entry(' . ($arguments[0] ?? '""') . ')',
            'ui_check_button' => 'cy_ui_check_button(' . ($arguments[0] ?? '""') . ')',
            'ui_check_active' => 'cy_ui_check_active(' . ($arguments[0] ?? '0') . ')',
            'ui_set_check_active' => 'cy_ui_set_check_active(' . implode(', ', $arguments) . ')',
            'ui_progress_bar' => 'cy_ui_progress_bar()',
            'ui_progress_fraction' => 'cy_ui_progress_fraction(' . ($arguments[0] ?? '0') . ')',
            'ui_set_progress_fraction' => 'cy_ui_set_progress_fraction('
                . implode(', ', $arguments) . ')',
            'ui_separator' => 'cy_ui_separator(' . ($arguments[0] ?? '0') . ')',
            'ui_popover' => 'cy_ui_popover()',
            'ui_popover_set_child' => 'cy_ui_popover_set_child('
                . implode(', ', $arguments) . ')',
            'ui_menu_button' => 'cy_ui_menu_button(' . ($arguments[0] ?? '""') . ')',
            'ui_menu_button_set_label' => 'cy_ui_menu_button_set_label('
                . implode(', ', $arguments) . ')',
            'ui_menu_button_set_popover' => 'cy_ui_menu_button_set_popover('
                . implode(', ', $arguments) . ')',
            'ui_menu_button_popup' => 'cy_ui_menu_button_popup('
                . ($arguments[0] ?? '0') . ')',
            'ui_menu_button_popdown' => 'cy_ui_menu_button_popdown('
                . ($arguments[0] ?? '0') . ')',
            'ui_menu' => 'cy_ui_menu()',
            'ui_menu_bar' => 'cy_ui_menu_bar(' . ($arguments[0] ?? '0') . ')',
            'ui_menu_add_item' => 'cy_ui_menu_add_item('
                . implode(', ', $arguments) . ')',
            'ui_menu_add_item_ex' => 'cy_ui_menu_add_item_ex('
                . implode(', ', $arguments) . ')',
            'ui_menu_add_check_item' => 'cy_ui_menu_add_check_item('
                . implode(', ', $arguments) . ')',
            'ui_menu_add_radio_item' => 'cy_ui_menu_add_radio_item('
                . implode(', ', $arguments) . ')',
            'ui_menu_set_check' => 'cy_ui_menu_set_check('
                . implode(', ', $arguments) . ')',
            'ui_menu_select_radio' => 'cy_ui_menu_select_radio('
                . ($arguments[0] ?? '0') . ')',
            'ui_menu_set_enabled' => 'cy_ui_menu_set_enabled('
                . implode(', ', $arguments) . ')',
            'ui_menu_is_enabled' => 'cy_ui_menu_is_enabled('
                . ($arguments[0] ?? '0') . ')',
            'ui_menu_activate' => 'cy_ui_menu_activate('
                . ($arguments[0] ?? '0') . ')',
            'ui_menu_add_separator' => 'cy_ui_menu_add_separator('
                . ($arguments[0] ?? '0') . ')',
            'ui_menu_add_submenu' => 'cy_ui_menu_add_submenu('
                . implode(', ', $arguments) . ')',
            'ui_shortcut' => 'cy_ui_shortcut(' . implode(', ', $arguments) . ')',
            'ui_image' => 'cy_ui_image(' . ($arguments[0] ?? '""') . ')',
            'ui_scrolled' => 'cy_ui_scrolled()',
            'ui_scrolled_set_child' => 'cy_ui_scrolled_set_child('
                . implode(', ', $arguments) . ')',
            'ui_string_list' => 'cy_ui_string_list()',
            'ui_string_list_append' => 'cy_ui_string_list_append('
                . implode(', ', $arguments) . ')',
            'ui_string_list_count' => 'cy_ui_string_list_count('
                . ($arguments[0] ?? '0') . ')',
            'ui_string_list_item' => 'cy_ui_string_list_item('
                . implode(', ', $arguments) . ')',
            'ui_string_list_on_changed' => 'cy_ui_string_list_on_changed('
                . implode(', ', $arguments) . ')',
            'ui_drop_down' => 'cy_ui_drop_down(' . ($arguments[0] ?? '0') . ')',
            'ui_drop_down_selected' => 'cy_ui_drop_down_selected('
                . ($arguments[0] ?? '0') . ')',
            'ui_set_drop_down_selected' => 'cy_ui_set_drop_down_selected('
                . implode(', ', $arguments) . ')',
            'ui_drop_down_text' => 'cy_ui_drop_down_text('
                . ($arguments[0] ?? '0') . ')',
            'ui_list_box' => 'cy_ui_list_box()',
            'ui_list_box_append' => 'cy_ui_list_box_append('
                . implode(', ', $arguments) . ')',
            'ui_list_box_selected' => 'cy_ui_list_box_selected('
                . ($arguments[0] ?? '0') . ')',
            'ui_list_box_select' => 'cy_ui_list_box_select('
                . implode(', ', $arguments) . ')',
            'ui_list_box_mode' => 'cy_ui_list_box_mode('
                . implode(', ', $arguments) . ')',
            'ui_list_box_activate' => 'cy_ui_list_box_activate('
                . implode(', ', $arguments) . ')',
            'ui_list_view' => 'cy_ui_list_view(' . implode(', ', $arguments) . ')',
            'ui_list_view_selected' => 'cy_ui_list_view_selected('
                . ($arguments[0] ?? '0') . ')',
            'ui_list_view_select' => 'cy_ui_list_view_select('
                . implode(', ', $arguments) . ')',
            'ui_list_view_set_single_click' => 'cy_ui_list_view_set_single_click('
                . implode(', ', $arguments) . ')',
            'ui_list_view_activate' => 'cy_ui_list_view_activate('
                . implode(', ', $arguments) . ')',
            'ui_set_name' => 'cy_ui_set_name(' . implode(', ', $arguments) . ')',
            'ui_set_size' => 'cy_ui_set_size(' . implode(', ', $arguments) . ')',
            'ui_add_class' => 'cy_ui_add_class(' . implode(', ', $arguments) . ')',
            'ui_set_tooltip' => 'cy_ui_set_tooltip(' . implode(', ', $arguments) . ')',
            'ui_set_sensitive' => 'cy_ui_set_sensitive(' . implode(', ', $arguments) . ')',
            'ui_add_css' => 'cy_ui_add_css(' . ($arguments[0] ?? '""') . ')',
            'ui_append' => 'cy_ui_append(' . implode(', ', $arguments) . ')',
            'ui_set_child' => 'cy_ui_set_child(' . implode(', ', $arguments) . ')',
            'ui_present' => 'cy_ui_present(' . ($arguments[0] ?? '0') . ')',
            'ui_set_text' => 'cy_ui_set_text(' . implode(', ', $arguments) . ')',
            'ui_label_text' => 'cy_ui_label_text(' . ($arguments[0] ?? '0') . ')',
            'ui_entry_text' => 'cy_ui_entry_text(' . ($arguments[0] ?? '0') . ')',
            'ui_entry_set_text' => 'cy_ui_entry_set_text(' . implode(', ', $arguments) . ')',
            'ui_activate_entry' => 'cy_ui_activate_entry(' . ($arguments[0] ?? '0') . ')',
            'ui_set_visible' => 'cy_ui_set_visible(' . implode(', ', $arguments) . ')',
            'ui_on_click' => 'cy_ui_on_click(' . ($arguments[0] ?? '0')
                . ', G_CALLBACK(cy_ui_widget_'
                . $this->identifier($this->constantString($instruction->arguments[1] ?? null) ?? '')
                . '), ' . $data . ')',
            'ui_on_activate' => 'cy_ui_on_activate(' . ($arguments[0] ?? '0')
                . ', G_CALLBACK(cy_ui_widget_'
                . $this->identifier($this->constantString($instruction->arguments[1] ?? null) ?? '')
                . '), ' . $data . ')',
            'ui_after' => 'cy_ui_after(' . ($arguments[0] ?? '0')
                . ', G_SOURCE_FUNC(cy_ui_timer_'
                . $this->identifier($this->constantString($instruction->arguments[1] ?? null) ?? '')
                . '), ' . $data . ')',
            'ui_click' => 'cy_ui_click(' . ($arguments[0] ?? '0') . ')',
            'ui_on_click_closure' => 'cy_ui_on_click_closure(' . implode(', ', $arguments) . ')',
            'ui_on_activate_closure' => 'cy_ui_on_activate_closure(' . implode(', ', $arguments) . ')',
            'ui_on_entry_changed_closure' => 'cy_ui_on_entry_changed_closure('
                . implode(', ', $arguments) . ')',
            'ui_on_toggle_closure' => 'cy_ui_on_toggle_closure(' . implode(', ', $arguments) . ')',
            'ui_on_drop_down_change_closure' => 'cy_ui_on_drop_down_change_closure('
                . implode(', ', $arguments) . ')',
            'ui_on_row_activated_closure' => 'cy_ui_on_row_activated_closure('
                . implode(', ', $arguments) . ')',
            'ui_on_list_view_activated_closure' => 'cy_ui_on_list_view_activated_closure('
                . implode(', ', $arguments) . ')',
            'ui_after_closure' => 'cy_ui_after_closure(' . implode(', ', $arguments) . ')',
            'ui_game_area' => 'cy_ui_game_area(' . implode(', ', $arguments) . ')',
            'ui_game_on_draw_closure' => 'cy_ui_game_on_draw_closure('
                . implode(', ', $arguments) . ')',
            'ui_game_start_closure' => 'cy_ui_game_start_closure('
                . implode(', ', $arguments) . ')',
            'ui_game_stop' => 'cy_ui_game_stop()',
            'ui_game_queue_draw' => 'cy_ui_game_queue_draw('
                . ($arguments[0] ?? '0') . ')',
            'ui_game_focus' => 'cy_ui_game_focus(' . ($arguments[0] ?? '0') . ')',
            'game_key_down' => 'cy_game_key_down(' . ($arguments[0] ?? '""') . ')',
            'game_mouse_x' => 'cy_game_mouse_x_position()',
            'game_mouse_y' => 'cy_game_mouse_y_position()',
            'game_mouse_down' => 'cy_game_mouse_down(' . ($arguments[0] ?? '0') . ')',
            'game_canvas_width' => 'cy_game_canvas_width('
                . ($arguments[0] ?? '0') . ')',
            'game_canvas_height' => 'cy_game_canvas_height('
                . ($arguments[0] ?? '0') . ')',
            'game_clear' => 'cy_game_clear(' . implode(', ', $arguments) . ')',
            'game_rect' => 'cy_game_rect(' . implode(', ', $arguments) . ')',
            'game_circle' => 'cy_game_circle(' . implode(', ', $arguments) . ')',
            'game_line' => 'cy_game_line(' . implode(', ', $arguments) . ')',
            'game_text' => 'cy_game_text(' . implode(', ', $arguments) . ')',
            'game_push' => 'cy_game_push(' . ($arguments[0] ?? '0') . ')',
            'game_pop' => 'cy_game_pop(' . ($arguments[0] ?? '0') . ')',
            'game_translate' => 'cy_game_translate(' . implode(', ', $arguments) . ')',
            'game_scale' => 'cy_game_scale(' . implode(', ', $arguments) . ')',
            'game_rotate' => 'cy_game_rotate('
                . ($arguments[0] ?? '0') . ', ' . ($arguments[1] ?? '0') . ')',
            'game_draw_image' => 'cy_game_draw_image('
                . implode(', ', $arguments) . ')',
            'game_draw_image_part' => 'cy_game_draw_image_part('
                . implode(', ', $arguments) . ')',
            'game_draw_image_part_alpha' => 'cy_game_draw_image_part_alpha('
                . implode(', ', $arguments) . ')',
            'game_image_width' => 'cy_game_image_width('
                . ($arguments[0] ?? '""') . ')',
            'game_image_height' => 'cy_game_image_height('
                . ($arguments[0] ?? '""') . ')',
            'ui_open_file' => 'cy_ui_open_file(' . implode(', ', $arguments) . ')',
            'ui_open_file_filtered' => 'cy_ui_open_file_filtered('
                . implode(', ', $arguments) . ')',
            'ui_save_file' => 'cy_ui_save_file(' . implode(', ', $arguments) . ')',
            'ui_save_file_filtered' => 'cy_ui_save_file_filtered('
                . implode(', ', $arguments) . ')',
            'ui_select_folder' => 'cy_ui_select_folder(' . implode(', ', $arguments) . ')',
            'ui_clipboard_set' => 'cy_ui_clipboard_set(' . ($arguments[0] ?? '""') . ')',
            'ui_clipboard_get' => 'cy_ui_clipboard_get(' . ($arguments[0] ?? 'NULL') . ')',
            'ui_notify' => 'cy_ui_notify(' . implode(', ', $arguments) . ')',
            'ui_export_pdf' => 'cy_ui_export_pdf(' . implode(', ', $arguments) . ')',
            'ui_print' => 'cy_ui_print(' . ($arguments[0] ?? '""') . ')',
            'ui_on_drop' => 'cy_ui_on_drop(' . ($arguments[0] ?? 'NULL') . ')',
            'ui_quit' => 'cy_ui_quit()',
            'ui_run' => 'cy_ui_run()',
            default => $this->functionName($instruction->name)
                . '(' . implode(', ', $arguments) . ')',
        };
    }

    private function jsonEncodeExpression(?Operand $operand): string
    {
        if ($operand === null) {
            return '"null"';
        }

        $type = $this->unwrapNullableType($operand->type);
        $value = $this->operand($operand);

        if ($type === 'null') {
            return '"null"';
        }

        if ($this->isNullableScalarType($operand->type)) {
            return 'cy_json_encode_opt_' . $type . '(' . $value . ')';
        }

        if ($type === 'int' || $type === 'float' || $type === 'bool') {
            return 'cy_json_encode_' . $type . '(' . $value . ')';
        }

        if ($type === 'string') {
            return 'cy_json_encode_string_value(' . $value . ')';
        }

        if ($this->isListType($type)) {
            return 'cy_json_encode_array(' . $value . ')';
        }

        if ($this->isMapType($type)) {
            return 'cy_json_encode_map(' . $value . ')';
        }

        throw new CompilerException('type non encodable en JSON : ' . $operand->type);
    }

    private function conversion(string $prefix, ?Operand $operand): string
    {
        if ($operand === null) {
            return '0';
        }

        $type = $operand->type;

        if ($this->isNullableScalarType($type)) {
            $inner = $this->unwrapNullableType($type);
            $target = substr($prefix, 3, -6);

            return 'cy_' . $target . '_from_opt_' . $inner
                . '(' . $this->operand($operand) . ')';
        }

        if ($this->isNullableType($type)) {
            return $prefix . $this->unwrapNullableType($type)
                . '(' . $this->operand($operand) . ')';
        }

        return $prefix . $type . '(' . $this->operand($operand) . ')';
    }

    private function absolute(?Operand $operand): string
    {
        if ($operand === null) {
            return '0';
        }

        $value = $this->operand($operand);

        return $operand->type === 'float' ? 'fabs(' . $value . ')' : 'llabs(' . $value . ')';
    }

    private function echoExpression(Operand $operand): string
    {
        if ($this->isUnionType($operand->type)) {
            if ($operand->value === null) {
                return 'cy_value_null()';
            }

            throw new CompilerException(
                'constante d’union non supportée : ' . $operand->type,
            );
        }

        if ($operand->type === 'null'
            || $operand->type === 'void'
            || $operand->type === 'never') {
            return '(void) 0';
        }

        if ($this->isNullableScalarType($operand->type)) {
            return 'cy_echo_opt_' . $this->unwrapNullableType($operand->type)
                . '(' . $this->operand($operand) . ')';
        }

        $type = $this->unwrapNullableType($operand->type);

        if ($this->isNullableType($operand->type) && $type !== 'string') {
            throw new CompilerException('echo d’une valeur nullable non scalaire non supporté');
        }

        if (isset($this->classes[$type])) {
            if ($this->isStringableType($type)) {
                return 'cy_echo_string(' . $this->stringableExpression($operand) . ')';
            }

            throw new CompilerException('echo d’un objet non supporté par le backend C');
        }

        if ($this->isCallableType($type)) {
            throw new CompilerException('echo d’une closure non supporté par le backend C');
        }

        if ($this->isArrayType($type)) {
            throw new CompilerException('echo d’un tableau non supporté par le backend C');
        }

        return 'cy_echo_' . $type . '(' . $this->operand($operand) . ')';
    }

    private function toString(Operand $operand): string
    {
        if ($operand->type === 'string' || $operand->type === '?string') {
            return $this->operand($operand);
        }

        if ($this->isNullableScalarType($operand->type)) {
            return 'cy_string_from_opt_' . $this->unwrapNullableType($operand->type)
                . '(' . $this->operand($operand) . ')';
        }

        if ($operand->type === 'null') {
            return '""';
        }

        $type = $this->unwrapNullableType($operand->type);

        if (isset($this->classes[$type])) {
            if ($this->isStringableType($type)) {
                return $this->stringableExpression($operand);
            }

            throw new CompilerException('conversion d’un objet en chaîne non supportée');
        }

        if ($this->isCallableType($type)) {
            throw new CompilerException('conversion d’une closure en chaîne non supportée');
        }

        if ($this->isArrayType($type)) {
            throw new CompilerException('conversion d’un tableau en chaîne non supportée');
        }

        return 'cy_string_from_' . $type . '(' . $this->operand($operand) . ')';
    }

    private function objectExpression(Operand $operand): string
    {
        $value = $this->operand($operand);
        $type = $this->unwrapNullableType($operand->type);

        if (isset($this->classes[$type])) {
            if ($this->classes[$type]->isInterface) {
                return '((CyObjectHeader *) ' . $value . ')';
            }

            return '((' . $this->classType($type) . ' *) ' . $value . ')';
        }

        return $value;
    }

    private function operand(Operand $operand): string
    {
        if ($operand instanceof CellOperand) {
            return $this->rawCell($operand->name);
        }

        if ($operand instanceof ConstantOperand) {
            return $this->constant($operand);
        }

        if ($operand instanceof VariableOperand) {
            return $this->variable($operand->name);
        }

        if ($operand instanceof TemporaryOperand) {
            return 't_' . $operand->id;
        }

        throw new CompilerException('opérande IR non supporté par le backend C');
    }

    private function constant(ConstantOperand $operand): string
    {
        if (is_array($operand->value) && $operand->value === []) {
            if ($this->isMapType($operand->type)) {
                return 'cy_map_new()';
            }

            if ($this->isListType($operand->type) || $operand->type === 'array') {
                return 'cy_array_new()';
            }
        }

        if ($operand->value === null) {
            if ($this->isUnionType($operand->type)) {
                return 'cy_value_null()';
            }

            if ($this->isNullableScalarType($operand->type)) {
                return $this->nullableScalarNone($operand->type);
            }

            if ($this->isListType($operand->type)) {
                return 'cy_array_new()';
            }

            if ($this->isMapType($operand->type)) {
                return 'cy_map_new()';
            }

            return 'NULL';
        }

        if (isset($this->enums[$operand->type])) {
            return (string) (int) $operand->value . 'LL';
        }

        return match ($operand->type) {
            'int' => (string) (int) $operand->value . 'LL',
            'float' => $this->floatLiteral((float) $operand->value),
            'bool' => ((bool) $operand->value) ? 'true' : 'false',
            'string' => $this->cString((string) $operand->value),
            'void' => 'NULL',
            'never' => 'NULL',
            default => throw new CompilerException('constante IR non supportée : ' . $operand->type),
        };
    }

    private function floatLiteral(float $value): string
    {
        $literal = json_encode($value, JSON_PRESERVE_ZERO_FRACTION);

        if (!is_string($literal)) {
            $literal = sprintf('%.17g', $value);
        }

        if (!str_contains($literal, '.')
            && !str_contains($literal, 'e')
            && !str_contains($literal, 'E')) {
            $literal .= '.0';
        }

        return $literal;
    }

    private function cString(string $value): string
    {
        if (str_contains($value, "\0")) {
            throw new CompilerException('octet nul non supporté dans une chaîne compilée');
        }

        return '"' . str_replace(
            ['\\', '"', "\n", "\r", "\t"],
            ['\\\\', '\\"', '\\n', '\\r', '\\t'],
            $value,
        ) . '"';
    }

    private function cType(string $type): string
    {
        if ($this->isUnionType($type)) {
            return 'CyValue';
        }

        if ($type === 'object') {
            return 'CyObjectHeader *';
        }

        if ($this->isNullableScalarType($type)) {
            return $this->nullableScalarCType($type);
        }

        $type = $this->unwrapNullableType($type);

        if (isset($this->enums[$type])) {
            return 'cy_int';
        }

        if ($this->isCallableType($type)) {
            return 'CyClosure *';
        }

        if (isset($this->classes[$type])) {
            return $this->classes[$type]->isInterface
                ? 'CyObjectHeader *'
                : $this->classType($type) . ' *';
        }

        if ($this->isMapType($type)) {
            return 'CyMap *';
        }

        if ($this->isListType($type)) {
            return 'CyArray *';
        }

        return match ($type) {
            'int' => 'cy_int',
            'float' => 'cy_float',
            'bool' => 'bool',
            'string' => 'const char *',
            'object' => 'CyObjectHeader *',
            'void' => 'void',
            'never' => 'void',
            default => throw new CompilerException('type C inconnu : ' . $type),
        };
    }

    private function defaultValue(string $type): string
    {
        if ($this->isUnionType($type) || $type === 'object') {
            return $this->isUnionType($type) ? 'cy_value_null()' : 'NULL';
        }

        if ($this->isNullableScalarType($type)) {
            return $this->nullableScalarNone($type);
        }

        if ($this->isNullableType($type)) {
            return 'NULL';
        }

        if ($this->isCallableType($type)) {
            return 'NULL';
        }

        if (isset($this->classes[$type])) {
            return 'NULL';
        }

        if (isset($this->enums[$type])) {
            return '0LL';
        }

        if ($this->isMapType($type)) {
            return 'cy_map_new()';
        }

        if ($this->isListType($type)) {
            return 'cy_array_new()';
        }

        return match ($type) {
            'int' => '0',
            'float' => '0.0',
            'bool' => 'false',
            'string' => '""',
            'never' => 'NULL',
            default => throw new CompilerException('type sans valeur par défaut : ' . $type),
        };
    }

    private function propertyDefaultValue(
        string $propertyType,
        string $valueType,
        mixed $value,
    ): string {
        if ($valueType === 'array' && $value === []) {
            if ($this->isMapType($propertyType)) {
                return 'cy_map_new()';
            }

            if ($this->isListType($propertyType) || $propertyType === 'array') {
                return 'cy_array_new()';
            }
        }

        if ($valueType === 'null') {
            if ($this->isUnionType($propertyType)) {
                return 'cy_value_null()';
            }

            return $this->isNullableScalarType($propertyType)
                ? $this->nullableScalarNone($propertyType)
                : 'NULL';
        }

        $literal = match ($valueType) {
            'int' => (string) (int) $value . 'LL',
            'float' => $this->floatLiteral((float) $value),
            'bool' => ((bool) $value) ? 'true' : 'false',
            'string' => $this->cString((string) $value),
            default => throw new CompilerException(
                'valeur par défaut de type inconnu : ' . $valueType,
            ),
        };

        if ($this->isUnionType($propertyType)) {
            return $this->unionValueExpression($literal, $valueType, $propertyType);
        }

        if ($this->isNullableScalarType($propertyType)) {
            $inner = $this->unwrapNullableType($propertyType);

            if ($inner === 'float' && $valueType === 'int') {
                $literal = '(cy_float) ' . $literal;
            }

            return $this->nullableScalarWrap($propertyType, $literal);
        }

        if ($propertyType === 'float' && $valueType === 'int') {
            return $this->floatLiteral((float) $value);
        }

        return $literal;
    }

    private function isListType(string $type): bool
    {
        $type = $this->unwrapNullableType($type);

        if ($type === 'array') {
            return true;
        }

        return str_starts_with($type, 'array<')
            && !str_starts_with($type, 'array<string,')
            && !str_starts_with($type, 'array<int,');
    }

    private function isMapType(string $type): bool
    {
        $type = $this->unwrapNullableType($type);

        return (str_starts_with($type, 'array<string,')
                || str_starts_with($type, 'array<int,'))
            && str_ends_with($type, '>');
    }

    private function mapKeyType(string $type): string
    {
        $type = $this->unwrapNullableType($type);

        return str_starts_with($type, 'array<int,') ? 'int' : 'string';
    }

    private function isArrayType(string $type): bool
    {
        return $this->isListType($type) || $this->isMapType($type);
    }

    private function isNullableType(string $type): bool
    {
        return str_starts_with($type, '?');
    }

    private function isUnionType(string $type): bool
    {
        if ($this->isCallableType($type)) {
            return false;
        }

        $depth = 0;
        $length = strlen($type);

        for ($index = 0; $index < $length; $index++) {
            $char = $type[$index];

            if ($char === '<' || $char === '(') {
                $depth++;
                continue;
            }

            if ($char === '>' || $char === ')') {
                $depth--;
                continue;
            }

            if ($char === '|' && $depth === 0) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function unionMembers(string $type): array
    {
        return $this->isUnionType($type) ? explode('|', $type) : [$type];
    }

    private function unionContains(string $type, string $member): bool
    {
        return in_array($member, $this->unionMembers($type), true);
    }

    private function unionValueExpression(
        string $value,
        string $sourceRaw,
        string $targetRaw,
    ): string {
        if ($sourceRaw === $targetRaw || $this->isUnionType($sourceRaw)) {
            return $value;
        }

        if ($sourceRaw === 'null') {
            return 'cy_value_null()';
        }

        if ($this->isNullableType($sourceRaw)) {
            $inner = $this->unwrapNullableType($sourceRaw);

            if (isset($this->enums[$inner])) {
                throw new CompilerException('enum nullable dans une union non supporté');
            }

            if (in_array($inner, ['int', 'float', 'bool'], true)) {
                return '(' . $value . '.has ? cy_value_' . $inner
                    . '(' . $value . '.value) : cy_value_null())';
            }

            if ($inner === 'string') {
                return '(' . $value . ' == NULL ? cy_value_null() : cy_value_string('
                    . $value . '))';
            }

            if (isset($this->classes[$inner])
                || $inner === 'object'
                || $this->isCallableType($inner)) {
                return '(' . $value . ' == NULL ? cy_value_null() : cy_value_object('
                    . $value . '))';
            }

            throw new CompilerException(
                'valeur nullable non convertible en union : ' . $sourceRaw,
            );
        }

        if (isset($this->enums[$sourceRaw])) {
            throw new CompilerException('enum dans une union non supporté');
        }

        if (isset($this->classes[$sourceRaw])
            || $sourceRaw === 'object'
            || $this->isCallableType($sourceRaw)) {
            return 'cy_value_object((void *) ' . $value . ')';
        }

        return match ($sourceRaw) {
            'int' => 'cy_value_int(' . $value . ')',
            'float' => 'cy_value_float(' . $value . ')',
            'bool' => 'cy_value_bool(' . $value . ')',
            'string' => 'cy_value_string(' . $value . ')',
            default => throw new CompilerException(
                'valeur non convertible en union : ' . $sourceRaw . ' vers ' . $targetRaw,
            ),
        };
    }

    private function unionExtractExpression(
        string $value,
        string $targetRaw,
    ): string {
        if ($targetRaw === 'null') {
            return 'NULL';
        }

        if ($targetRaw === 'object') {
            return '(CyObjectHeader *) (' . $value . ').as.object';
        }

        if (isset($this->classes[$targetRaw])) {
            $cast = $this->classes[$targetRaw]->isInterface
                ? 'CyObjectHeader *'
                : $this->classType($targetRaw) . ' *';

            return '(' . $cast . ') (' . $value . ').as.object';
        }

        return match ($targetRaw) {
            'int' => '(' . $value . ').as.integer',
            'float' => '(' . $value . ').as.floating',
            'bool' => '(' . $value . ').as.boolean',
            'string' => '(' . $value . ').as.string',
            default => throw new CompilerException(
                'membre d’union non extrait : ' . $targetRaw,
            ),
        };
    }

    private function typeCheckExpression(Operand $operand, string $member): string
    {
        $source = $operand->type;
        $value = $this->operand($operand);

        if ($this->isUnionType($source)) {
            return match ($member) {
                'int' => '(' . $value . '.type == CY_VALUE_INT)',
                'float' => '(' . $value . '.type == CY_VALUE_FLOAT)',
                'bool' => '(' . $value . '.type == CY_VALUE_BOOL)',
                'string' => '(' . $value . '.type == CY_VALUE_STRING)',
                'object' => '(' . $value . '.type == CY_VALUE_OBJECT)',
                'null' => '(' . $value . '.type == CY_VALUE_NULL)',
                default => 'false',
            };
        }

        if ($member === 'null') {
            if ($source === 'null') {
                return 'true';
            }

            if ($this->isNullableType($source)) {
                $inner = $this->unwrapNullableType($source);

                return in_array($inner, ['int', 'float', 'bool'], true)
                    ? '(!' . $value . '.has)'
                    : '(' . $value . ' == NULL)';
            }

            return 'false';
        }

        if ($member === 'object') {
            $sourceType = $this->unwrapNullableType($source);

            if ($sourceType === 'object') {
                return $this->isNullableType($source)
                    ? '(' . $value . ' != NULL)'
                    : 'true';
            }

            if (isset($this->classes[$sourceType]) || $this->isCallableType($sourceType)) {
                return $this->isNullableType($source)
                    ? '(' . $value . ' != NULL)'
                    : 'true';
            }

            return 'false';
        }

        if ($this->unwrapNullableType($source) !== $member) {
            return 'false';
        }

        if (!$this->isNullableType($source)) {
            return 'true';
        }

        return in_array($member, ['int', 'float', 'bool'], true)
            ? '(' . $value . '.has)'
            : '(' . $value . ' != NULL)';
    }

    private function isNullableScalarType(string $type): bool
    {
        if (!$this->isNullableType($type)) {
            return false;
        }

        $inner = $this->unwrapNullableType($type);

        return in_array($inner, ['int', 'float', 'bool'], true)
            || isset($this->enums[$inner]);
    }

    private function nullableScalarCType(string $type): string
    {
        $inner = $this->unwrapNullableType($type);

        if (isset($this->enums[$inner])) {
            return 'CyOptInt';
        }

        return match ($inner) {
            'int' => 'CyOptInt',
            'float' => 'CyOptFloat',
            'bool' => 'CyOptBool',
            default => throw new CompilerException(
                'scalaire nullable inconnu : ' . $type,
            ),
        };
    }

    private function nullableScalarWrap(string $type, string $value): string
    {
        $inner = $this->unwrapNullableType($type);

        if (isset($this->enums[$inner])) {
            return '(CyOptInt){true, ' . $value . '}';
        }

        return match ($inner) {
            'int' => '(CyOptInt){true, ' . $value . '}',
            'float' => '(CyOptFloat){true, ' . $value . '}',
            'bool' => '(CyOptBool){true, ' . $value . '}',
            default => throw new CompilerException(
                'scalaire nullable inconnu : ' . $type,
            ),
        };
    }

    private function nullableScalarNone(string $type): string
    {
        $inner = $this->unwrapNullableType($type);

        if (isset($this->enums[$inner])) {
            return '(CyOptInt){false, 0}';
        }

        return match ($inner) {
            'int' => '(CyOptInt){false, 0}',
            'float' => '(CyOptFloat){false, 0.0}',
            'bool' => '(CyOptBool){false, false}',
            default => throw new CompilerException(
                'scalaire nullable inconnu : ' . $type,
            ),
        };
    }

    private function unwrapNullableType(string $type): string
    {
        return $this->isNullableType($type) ? substr($type, 1) : $type;
    }

    private function arrayElementSuffix(string $type): string
    {
        if ($this->isUnionType($type)) {
            return 'value';
        }

        if ($this->isNullableScalarType($type)) {
            return 'opt_' . $this->unwrapNullableType($type);
        }

        if ($this->isNullableType($type)) {
            $inner = $this->unwrapNullableType($type);

            if ($inner === 'string') {
                return 'string';
            }

            if (isset($this->classes[$inner])) {
                return 'object';
            }

            if ($this->isListType($inner)) {
                return 'array';
            }

            if ($this->isMapType($inner)) {
                return 'map';
            }
        }

        if (isset($this->classes[$type])) {
            return 'object';
        }

        if ($this->isMapType($type)) {
            return 'map';
        }

        if ($this->isListType($type)) {
            return 'array';
        }

        return $type;
    }

    private function functionName(string $name): string
    {
        return 'fn_' . $this->identifier($name);
    }

    private function methodFunctionName(string $class, string $method): string
    {
        return 'fn_' . $this->identifier($class) . '__' . $this->identifier($method);
    }

    private function classType(string $name): string
    {
        return 'CyObj_' . $this->identifier($name);
    }

    private function isSubclassOf(string $child, string $parent): bool
    {
        $current = $child;
        $seen = [];

        while ($current !== null && isset($this->classes[$current]) && !isset($seen[$current])) {
            if ($current === $parent) {
                return true;
            }

            $seen[$current] = true;
            $current = $this->classes[$current]->parentName;
        }

        return false;
    }

    private function implementsInterface(string $class, string $interface): bool
    {
        $current = $class;
        $seen = [];

        while ($current !== null && isset($this->classes[$current]) && !isset($seen[$current])) {
            $info = $this->classes[$current];

            if (in_array($interface, $info->interfaces, true)) {
                return true;
            }

            $seen[$current] = true;
            $current = $info->parentName;
        }

        return false;
    }

    private function isAssignable(string $actual, string $expected): bool
    {
        if ($actual === $expected) {
            return true;
        }

        if (!isset($this->classes[$actual]) || !isset($this->classes[$expected])) {
            return false;
        }

        if ($this->classes[$expected]->isInterface) {
            return $this->implementsInterface($actual, $expected);
        }

        return $this->isSubclassOf($actual, $expected);
    }

    private function inArrayNeedle(Operand $operand): string
    {
        $value = $this->operand($operand);
        $type = $this->unwrapNullableType($operand->type);

        if (isset($this->enums[$type])) {
            $type = 'int';
        }

        if ($this->isNullableScalarType($operand->type)) {
            $suffix = match ($type) {
                'int' => 'int',
                'float' => 'float',
                'bool' => 'bool',
                default => 'object',
            };

            return '(' . $value . '.has ? cy_value_' . $suffix
                . '(' . $value . '.value) : cy_value_null())';
        }

        if ($this->isNullableType($operand->type)) {
            return '(' . $value . ' == NULL ? cy_value_null() : cy_value_object('
                . $value . '))';
        }

        if ($this->isMapType($operand->type)) {
            return 'cy_value_map(' . $value . ')';
        }

        if ($this->isListType($operand->type)) {
            return 'cy_value_array(' . $value . ')';
        }

        if (isset($this->classes[$type])) {
            return 'cy_value_object(' . $value . ')';
        }

        return match ($type) {
            'int' => 'cy_value_int(' . $value . ')',
            'float' => 'cy_value_float(' . $value . ')',
            'bool' => 'cy_value_bool(' . $value . ')',
            'string' => 'cy_value_string(' . $value . ')',
            default => 'cy_value_null()',
        };
    }

    private function valueExpression(Operand $value, string $targetType): string
    {
        if ($this->isMapType($targetType)) {
            return 'cy_map_copy(' . $this->operand($value) . ')';
        }

        if ($this->isListType($targetType)) {
            return 'cy_array_copy(' . $this->operand($value) . ')';
        }

        return $this->castOperand($value, $targetType);
    }

    private function castOperand(Operand $operand, string $targetType): string
    {
        $value = $this->operand($operand);
        $sourceRaw = $operand->type;
        $targetRaw = $targetType;

        if ($this->isUnionType($targetRaw)) {
            return $this->unionValueExpression($value, $sourceRaw, $targetRaw);
        }

        if ($this->isUnionType($sourceRaw)) {
            return $this->unionExtractExpression($value, $targetRaw);
        }

        if ($this->unwrapNullableType($targetRaw) === 'object') {
            if ($sourceRaw === 'object' || $sourceRaw === '?object') {
                return $value;
            }

            $sourceType = $this->unwrapNullableType($sourceRaw);

            if (isset($this->classes[$sourceType]) || $this->isCallableType($sourceType)) {
                if ($this->isNullableType($sourceRaw)) {
                    return '(' . $value . ' == NULL ? NULL : (CyObjectHeader *) ' . $value . ')';
                }

                return '(CyObjectHeader *) ' . $value;
            }

            return $value;
        }

        if ($this->unwrapNullableType($targetRaw) !== 'object') {
            $targetType = $this->unwrapNullableType($targetRaw);
            $sourceType = $this->unwrapNullableType($sourceRaw);

            if ($sourceType === 'object'
                && (isset($this->classes[$targetType]) || $this->isCallableType($targetType))) {
                return '(' . $this->cType($targetType) . ') ' . $value;
            }
        }

        if ($this->isNullableScalarType($targetRaw)) {
            $inner = $this->unwrapNullableType($targetRaw);

            if ($sourceRaw === 'null') {
                return $this->nullableScalarNone($targetRaw);
            }

            if ($this->isNullableScalarType($sourceRaw)) {
                return $value;
            }

            if ($sourceRaw === $inner) {
                return $this->nullableScalarWrap($targetRaw, $value);
            }

            if ($inner === 'float' && $sourceRaw === 'int') {
                return $this->nullableScalarWrap($targetRaw, '(cy_float) ' . $value);
            }

            return $value;
        }

        if ($this->isNullableScalarType($sourceRaw)) {
            $sourceInner = $this->unwrapNullableType($sourceRaw);
            $targetInner = $this->unwrapNullableType($targetRaw);

            if ($this->isNullableType($targetRaw)
                && $this->enumImplementsInterface($sourceInner, $targetInner)) {
                return '(' . $value . '.has ? cy_enum_box_'
                    . $this->identifier($sourceInner) . '(' . $value . '.value) : NULL)';
            }

            throw new CompilerException(
                'valeur nullable scalaire non extractible implicitement : '
                . $sourceRaw . ' vers ' . $targetRaw,
            );
        }

        $sourceType = $this->unwrapNullableType($sourceRaw);
        $targetType = $this->unwrapNullableType($targetRaw);

        if ($this->enumImplementsInterface($sourceType, $targetType)) {
            return 'cy_enum_box_' . $this->identifier($sourceType) . '(' . $value . ')';
        }

        if ($targetType === $sourceType) {
            return $value;
        }

        if (isset($this->classes[$targetType])
            && isset($this->classes[$sourceType])
            && $this->isAssignable($sourceType, $targetType)) {
            if ($this->classes[$targetType]->isInterface) {
                return '(CyObjectHeader *) ' . $value;
            }

            return '(' . $this->classType($targetType) . ' *) ' . $value;
        }

        return $value;
    }

    private function isStringableType(string $type): bool
    {
        $type = $this->unwrapNullableType($type);

        if ($type === 'Stringable') {
            return true;
        }

        $class = $this->classes[$type] ?? null;

        while ($class !== null) {
            if (in_array('Stringable', $class->interfaces, true)) {
                return true;
            }

            $class = $class->parentName === null
                ? null
                : ($this->classes[$class->parentName] ?? null);
        }

        return false;
    }

    private function stringableExpression(Operand $operand): string
    {
        $type = $this->unwrapNullableType($operand->type);
        $class = $this->classes[$type]
            ?? throw new CompilerException('classe Stringable absente : ' . $type);
        $method = $class->methods['__toString']
            ?? throw new CompilerException('méthode __toString absente : ' . $type);
        $slot = $class->vtableSlots['__toString']
            ?? throw new CompilerException('slot __toString absent : ' . $type);
        $object = $this->objectExpression($operand);

        if ($class->isInterface) {
            $vtable = '((CyVTable_' . $this->identifier($class->name) . ' *) '
                . '((CyObjectHeader *) ' . $object . ')->cy_ifaces['
                . ($class->interfaceId ?? 0) . '])';
        } else {
            $vtable = '((CyVTable_' . $this->identifier($class->name) . ' *) '
                . $object . '->header.cy_vtable)';
        }

        return '((const char * (*)(void *)) ' . $vtable . '->slots['
            . $slot . '])(' . $object . ')';
    }

    private function property(string $name): string
    {
        return 'p_' . $this->identifier($name);
    }

    private function variable(string $name): string
    {
        if (isset($this->closureByRefCaptures[$name])) {
            return '(*' . $this->closureByRefCaptures[$name] . ')';
        }

        if ($this->closureCaptures !== null && isset($this->closureCaptures[$name])) {
            return $this->closureCaptures[$name];
        }

        if (isset($this->byRefVariables[$name])) {
            return '(*' . $this->parameterVariable($name) . ')';
        }

        if (isset($this->boxedVariables[$name])) {
            return '(*' . $this->cellVariable($name) . ')';
        }

        return 'v_' . $this->identifier($name);
    }

    private function rawCell(string $name): string
    {
        if (isset($this->closureByRefCaptures[$name])) {
            return $this->closureByRefCaptures[$name];
        }

        if (isset($this->boxedVariables[$name])) {
            return $this->cellVariable($name);
        }

        throw new CompilerException('cellule de capture absente : ' . $name);
    }

    private function identifier(string $name): string
    {
        $identifier = str_replace('\\', '__', $name);
        $identifier = preg_replace('/[^A-Za-z0-9_]/', '_', $identifier) ?? 'value';

        if ($identifier === '' || ctype_digit($identifier[0])) {
            $identifier = '_' . $identifier;
        }

        return $identifier;
    }
}
