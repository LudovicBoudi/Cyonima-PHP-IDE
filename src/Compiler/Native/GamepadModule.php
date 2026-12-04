<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Native;

/**
 * Module manettes basé sur libmanette (Linux).
 *
 * Un seul contrôleur est suivi à la fois ; le dernier connecté gagne.
 * Les codes logiques exposés à PHP sont stables, les codes evdev restent
 * internes au module.
 */
final class GamepadModule implements NativeModule
{
    public function name(): string
    {
        return 'gamepad';
    }

    public function functions(): array
    {
        return [
            'gamepad_init' => new NativeFunction('gamepad_init', [], 'bool'),
            'gamepad_connected' => new NativeFunction('gamepad_connected', [], 'bool'),
            'gamepad_name' => new NativeFunction('gamepad_name', [], 'string'),
            'gamepad_button_down' => new NativeFunction(
                'gamepad_button_down',
                ['button' => 'int'],
                'bool',
            ),
            'gamepad_axis' => new NativeFunction(
                'gamepad_axis',
                ['axis' => 'int'],
                'float',
            ),
            'gamepad_rumble' => new NativeFunction(
                'gamepad_rumble',
                [
                    'strong' => 'int',
                    'weak' => 'int',
                    'milliseconds' => 'int',
                ],
                'bool',
            ),
        ];
    }

    public function includes(): array
    {
        return [
            '#include <libmanette.h>',
            '#include <linux/input-event-codes.h>',
        ];
    }

    public function source(): string
    {
        return <<<'C'
            static ManetteMonitor *cy_gamepad_monitor = NULL;
            static ManetteDevice *cy_gamepad_device = NULL;
            static bool cy_gamepad_ready = false;
            static bool cy_gamepad_buttons[512];
            static double cy_gamepad_axes[64];

            static void cy_gamepad_clear_state(void)
            {
                memset(cy_gamepad_buttons, 0, sizeof cy_gamepad_buttons);
                memset(cy_gamepad_axes, 0, sizeof cy_gamepad_axes);
            }

            static void cy_gamepad_button_pressed(
                ManetteDevice *device,
                ManetteEvent *event,
                gpointer data
            ) {
                (void) device;
                (void) data;

                guint16 button = 0;

                if (manette_event_get_button(event, &button) && button < 512) {
                    cy_gamepad_buttons[button] = true;
                }
            }

            static void cy_gamepad_button_released(
                ManetteDevice *device,
                ManetteEvent *event,
                gpointer data
            ) {
                (void) device;
                (void) data;

                guint16 button = 0;

                if (manette_event_get_button(event, &button) && button < 512) {
                    cy_gamepad_buttons[button] = false;
                }
            }

            static void cy_gamepad_absolute_axis(
                ManetteDevice *device,
                ManetteEvent *event,
                gpointer data
            ) {
                (void) device;
                (void) data;

                guint16 axis = 0;
                double value = 0.0;

                if (manette_event_get_absolute(event, &axis, &value) && axis < 64) {
                    cy_gamepad_axes[axis] = value;
                }
            }

            static void cy_gamepad_attach(ManetteDevice *device)
            {
                if (device == NULL || cy_gamepad_device == device) {
                    return;
                }

                if (cy_gamepad_device != NULL) {
                    g_object_unref(cy_gamepad_device);
                }

                cy_gamepad_device = g_object_ref(device);
                cy_gamepad_clear_state();

                g_signal_connect(
                    device,
                    "button-press-event",
                    G_CALLBACK(cy_gamepad_button_pressed),
                    NULL
                );
                g_signal_connect(
                    device,
                    "button-release-event",
                    G_CALLBACK(cy_gamepad_button_released),
                    NULL
                );
                g_signal_connect(
                    device,
                    "absolute-axis-event",
                    G_CALLBACK(cy_gamepad_absolute_axis),
                    NULL
                );
            }

            static void cy_gamepad_connected(
                ManetteMonitor *monitor,
                ManetteDevice *device,
                gpointer data
            ) {
                (void) monitor;
                (void) data;

                cy_gamepad_attach(device);
            }

            static void cy_gamepad_disconnected(
                ManetteMonitor *monitor,
                ManetteDevice *device,
                gpointer data
            ) {
                (void) monitor;
                (void) data;

                if (cy_gamepad_device == device) {
                    g_object_unref(cy_gamepad_device);
                    cy_gamepad_device = NULL;
                    cy_gamepad_clear_state();
                }
            }

            static bool cy_gamepad_ensure(void)
            {
                if (cy_gamepad_ready) {
                    return true;
                }

                cy_gamepad_monitor = manette_monitor_new();

                if (cy_gamepad_monitor == NULL) {
                    return false;
                }

                g_signal_connect(
                    cy_gamepad_monitor,
                    "device-connected",
                    G_CALLBACK(cy_gamepad_connected),
                    NULL
                );
                g_signal_connect(
                    cy_gamepad_monitor,
                    "device-disconnected",
                    G_CALLBACK(cy_gamepad_disconnected),
                    NULL
                );

                ManetteMonitorIter *iterator = manette_monitor_iterate(
                    cy_gamepad_monitor
                );
                ManetteDevice *device = NULL;

                if (iterator != NULL) {
                    while (manette_monitor_iter_next(iterator, &device)) {
                        cy_gamepad_attach(device);
                    }

                    manette_monitor_iter_free(iterator);
                }

                cy_gamepad_ready = true;

                return true;
            }

            static guint16 cy_gamepad_button_code(cy_int button)
            {
                switch (button) {
                    case 0: return BTN_SOUTH;
                    case 1: return BTN_EAST;
                    case 2: return BTN_X;
                    case 3: return BTN_Y;
                    case 4: return BTN_TL;
                    case 5: return BTN_TR;
                    case 6: return BTN_TL2;
                    case 7: return BTN_TR2;
                    case 8: return BTN_THUMBL;
                    case 9: return BTN_THUMBR;
                    case 10: return BTN_START;
                    case 11: return BTN_SELECT;
                    case 12: return BTN_MODE;
                    case 13: return BTN_DPAD_UP;
                    case 14: return BTN_DPAD_DOWN;
                    case 15: return BTN_DPAD_LEFT;
                    case 16: return BTN_DPAD_RIGHT;
                    default: return 0;
                }
            }

            static guint16 cy_gamepad_axis_code(cy_int axis)
            {
                switch (axis) {
                    case 0: return ABS_X;
                    case 1: return ABS_Y;
                    case 2: return ABS_RX;
                    case 3: return ABS_RY;
                    case 4: return ABS_Z;
                    case 5: return ABS_RZ;
                    default: return 0;
                }
            }

            static bool fn_gamepad_init(void)
            {
                return cy_gamepad_ensure();
            }

            static bool fn_gamepad_connected(void)
            {
                return cy_gamepad_ensure() && cy_gamepad_device != NULL;
            }

            static const char *fn_gamepad_name(void)
            {
                if (!cy_gamepad_ensure() || cy_gamepad_device == NULL) {
                    return cy_strdup("");
                }

                const char *name = manette_device_get_name(cy_gamepad_device);

                return cy_strdup(name == NULL ? "" : name);
            }

            static bool fn_gamepad_button_down(cy_int button)
            {
                if (!cy_gamepad_ensure()) {
                    return false;
                }

                guint16 code = cy_gamepad_button_code(button);

                if (code == 0 || code >= 512) {
                    return false;
                }

                return cy_gamepad_buttons[code];
            }

            static cy_float fn_gamepad_axis(cy_int axis)
            {
                if (!cy_gamepad_ensure()) {
                    return 0.0;
                }

                guint16 code = cy_gamepad_axis_code(axis);

                if (code == 0 || code >= 64) {
                    return 0.0;
                }

                return (cy_float) cy_gamepad_axes[code];
            }

            static bool fn_gamepad_rumble(
                cy_int strong,
                cy_int weak,
                cy_int milliseconds
            ) {
                if (!cy_gamepad_ensure() || cy_gamepad_device == NULL) {
                    return false;
                }

                return manette_device_rumble(
                    cy_gamepad_device,
                    (guint16) strong,
                    (guint16) weak,
                    (guint16) milliseconds
                );
            }
            C;
    }

    public function pkgConfig(): ?string
    {
        return 'manette-0.2';
    }

    public function linkFlags(): string
    {
        return '-lmanette-0.2';
    }

    public function flatpakLibraries(): array
    {
        return ['libmanette-0.2.so.0'];
    }
}
