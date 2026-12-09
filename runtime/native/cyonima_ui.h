#ifndef CYONIMA_UI_H
#define CYONIMA_UI_H

/*
 * Runtime UI natif minimal pour le sous-ensemble PHP compilé par Cyonima.
 *
 * Les widgets sont référencés par des handles entiers (1..N). Le compilateur
 * génère les wrappers de callbacks et relie les fonctions PHP aux signaux GTK.
 * Cette couche est volontairement procédurale : la façade objet
 * `Cyonima\UI` sera construite au-dessus dans une étape ultérieure.
 */

#include "cyonima_runtime.h"

#include <gtk/gtk.h>
#include <gio/gio.h>
#include <gdk-pixbuf/gdk-pixbuf.h>
#include <cairo-pdf.h>

#define CY_UI_MIN_WIDGETS 32

static GtkWidget **cy_ui_widgets = NULL;
static int cy_ui_widget_count = 0;
static int cy_ui_widget_capacity = 0;
static bool cy_ui_initialized = false;
static GMainLoop *cy_ui_loop = NULL;
static GtkWidget *cy_ui_primary_window = NULL;
static GApplication *cy_ui_application = NULL;

static inline void cy_ui_error(const char *message)
{
    fprintf(stderr, "cyonima ui: %s\n", message);
    exit(1);
}

static inline void cy_ui_window_destroyed(GtkWidget *widget, gpointer data)
{
    (void) widget;
    (void) data;

    if (cy_ui_loop != NULL && g_main_loop_is_running(cy_ui_loop)) {
        g_main_loop_quit(cy_ui_loop);
    }
}

static inline int cy_ui_register(GtkWidget *widget)
{
    if (widget == NULL) {
        cy_ui_error("widget NULL");
    }

    if (cy_ui_widget_count >= cy_ui_widget_capacity) {
        int capacity = cy_ui_widget_capacity == 0
            ? CY_UI_MIN_WIDGETS
            : cy_ui_widget_capacity * 2;
        GtkWidget **widgets = (GtkWidget **) realloc(
            cy_ui_widgets,
            sizeof(GtkWidget *) * (size_t) capacity
        );

        if (widgets == NULL) {
            cy_ui_error("extension du registre de widgets impossible");
        }

        cy_ui_widgets = widgets;
        cy_ui_widget_capacity = capacity;
    }

    cy_ui_widgets[cy_ui_widget_count] = widget;

    return ++cy_ui_widget_count;
}

static inline GtkWidget *cy_ui_widget(cy_int handle)
{
    if (handle <= 0 || handle > cy_ui_widget_count) {
        cy_ui_error("handle de widget invalide");
    }

    return cy_ui_widgets[handle - 1];
}

static GObject **cy_ui_models = NULL;
static int cy_ui_model_count = 0;
static int cy_ui_model_capacity = 0;

static inline int cy_ui_register_model(GObject *model)
{
    if (model == NULL) {
        cy_ui_error("modèle NULL");
    }

    if (cy_ui_model_count >= cy_ui_model_capacity) {
        int capacity = cy_ui_model_capacity == 0
            ? 8
            : cy_ui_model_capacity * 2;
        GObject **models = (GObject **) realloc(
            cy_ui_models,
            sizeof(GObject *) * (size_t) capacity
        );

        if (models == NULL) {
            cy_ui_error("extension du registre de modèles impossible");
        }

        cy_ui_models = models;
        cy_ui_model_capacity = capacity;
    }

    cy_ui_models[cy_ui_model_count] = model;

    return ++cy_ui_model_count;
}

static inline GObject *cy_ui_model(cy_int handle)
{
    if (handle <= 0 || handle > cy_ui_model_count) {
        cy_ui_error("handle de modèle invalide");
    }

    return cy_ui_models[handle - 1];
}

static GMenu **cy_ui_menus = NULL;
static int cy_ui_menu_count = 0;
static int cy_ui_menu_capacity = 0;
static GSimpleActionGroup *cy_ui_menu_group = NULL;
static int cy_ui_menu_action_count = 0;

static inline int cy_ui_register_menu(GMenu *menu)
{
    if (menu == NULL) {
        cy_ui_error("menu NULL");
    }

    if (cy_ui_menu_count >= cy_ui_menu_capacity) {
        int capacity = cy_ui_menu_capacity == 0 ? 8 : cy_ui_menu_capacity * 2;
        GMenu **menus = (GMenu **) realloc(
            cy_ui_menus,
            sizeof(GMenu *) * (size_t) capacity
        );

        if (menus == NULL) {
            cy_ui_error("extension du registre de menus impossible");
        }

        cy_ui_menus = menus;
        cy_ui_menu_capacity = capacity;
    }

    cy_ui_menus[cy_ui_menu_count] = menu;

    return ++cy_ui_menu_count;
}

static inline cy_int cy_ui_menu(void)
{
    return cy_ui_register_menu(g_menu_new());
}

static inline GMenu *cy_ui_menu_model(cy_int handle)
{
    if (handle <= 0 || handle > cy_ui_menu_count) {
        cy_ui_error("handle de menu invalide");
    }

    return cy_ui_menus[handle - 1];
}

static inline GSimpleActionGroup *cy_ui_menu_actions(void)
{
    if (cy_ui_menu_group == NULL) {
        cy_ui_menu_group = g_simple_action_group_new();
    }

    return cy_ui_menu_group;
}

typedef struct CyUiRadioGroup CyUiRadioGroup;

typedef struct {
    GAction *action;
    char *value;
} CyUiRadioEntry;

struct CyUiRadioGroup {
    char *name;
    CyUiRadioEntry *entries;
    int count;
    int capacity;
};

typedef struct {
    CyUiRadioGroup *group;
    char *value;
    CyClosure *closure;
} CyUiRadioItem;

static CyUiRadioGroup *cy_ui_radio_groups = NULL;
static int cy_ui_radio_group_count = 0;

static inline CyUiRadioGroup *cy_ui_radio_group(const char *name)
{
    for (int index = 0; index < cy_ui_radio_group_count; index++) {
        if (strcmp(cy_ui_radio_groups[index].name, name) == 0) {
            return &cy_ui_radio_groups[index];
        }
    }

    CyUiRadioGroup *groups = (CyUiRadioGroup *) realloc(
        cy_ui_radio_groups,
        sizeof(CyUiRadioGroup) * (size_t) (cy_ui_radio_group_count + 1)
    );

    if (groups == NULL) {
        cy_ui_error("extension du registre de groupes radio impossible");
    }

    cy_ui_radio_groups = groups;
    CyUiRadioGroup *group = &cy_ui_radio_groups[cy_ui_radio_group_count++];
    memset(group, 0, sizeof(CyUiRadioGroup));
    group->name = g_strdup(name);

    return group;
}

static inline void cy_ui_radio_group_add(
    CyUiRadioGroup *group,
    GAction *action,
    const char *value
) {
    if (group->count >= group->capacity) {
        int capacity = group->capacity == 0 ? 4 : group->capacity * 2;
        CyUiRadioEntry *entries = (CyUiRadioEntry *) realloc(
            group->entries,
            sizeof(CyUiRadioEntry) * (size_t) capacity
        );

        if (entries == NULL) {
            cy_ui_error("extension d’un groupe radio impossible");
        }

        group->entries = entries;
        group->capacity = capacity;
    }

    group->entries[group->count].action = G_ACTION(g_object_ref(action));
    group->entries[group->count].value = g_strdup(value);
    group->count++;
}

static inline void cy_ui_init(const char *app_id)
{
    (void) app_id;

    if (cy_ui_initialized) {
        return;
    }

    gtk_init();
    cy_ui_loop = g_main_loop_new(NULL, FALSE);
    cy_ui_initialized = true;

    cy_ui_application = g_application_new(
        app_id != NULL && *app_id != '\0' ? app_id : "com.cyonima.application",
        G_APPLICATION_NON_UNIQUE
    );

    if (cy_ui_application != NULL) {
        g_application_register(cy_ui_application, NULL, NULL);
    }

    if (cy_ui_loop == NULL) {
        cy_ui_error("boucle GTK impossible");
    }
}

static inline cy_int cy_ui_window(const char *title, cy_int width, cy_int height)
{
    if (!cy_ui_initialized) {
        cy_ui_error("appelez ui_init() avant ui_window()");
    }

    GtkWidget *window = gtk_window_new();
    gtk_window_set_title(GTK_WINDOW(window), title);
    gtk_window_set_default_size(GTK_WINDOW(window), (int) width, (int) height);
    g_signal_connect(window, "destroy", G_CALLBACK(cy_ui_window_destroyed), NULL);

    if (cy_ui_primary_window == NULL) {
        cy_ui_primary_window = window;
    }

    return cy_ui_register(window);
}

static inline cy_int cy_ui_box(cy_int vertical, cy_int spacing)
{
    GtkWidget *box = gtk_box_new(
        vertical ? GTK_ORIENTATION_VERTICAL : GTK_ORIENTATION_HORIZONTAL,
        (int) spacing
    );

    return cy_ui_register(box);
}

static inline cy_int cy_ui_label(const char *text)
{
    return cy_ui_register(gtk_label_new(text));
}

static inline cy_int cy_ui_button(const char *text)
{
    return cy_ui_register(gtk_button_new_with_label(text));
}

static inline cy_int cy_ui_entry(const char *placeholder)
{
    GtkWidget *entry = gtk_entry_new();

    if (placeholder != NULL && placeholder[0] != '\0') {
        gtk_entry_set_placeholder_text(GTK_ENTRY(entry), placeholder);
    }

    return cy_ui_register(entry);
}

static inline cy_int cy_ui_check_button(const char *label)
{
    return cy_ui_register(gtk_check_button_new_with_label(label));
}

static inline bool cy_ui_check_active(cy_int handle)
{
    return gtk_check_button_get_active(GTK_CHECK_BUTTON(cy_ui_widget(handle)));
}

static inline void cy_ui_set_check_active(cy_int handle, bool active)
{
    gtk_check_button_set_active(
        GTK_CHECK_BUTTON(cy_ui_widget(handle)),
        active
    );
}

static inline cy_int cy_ui_progress_bar(void)
{
    return cy_ui_register(gtk_progress_bar_new());
}

static inline cy_float cy_ui_progress_fraction(cy_int handle)
{
    return (cy_float) gtk_progress_bar_get_fraction(
        GTK_PROGRESS_BAR(cy_ui_widget(handle))
    );
}

static inline void cy_ui_set_progress_fraction(cy_int handle, cy_float fraction)
{
    gtk_progress_bar_set_fraction(
        GTK_PROGRESS_BAR(cy_ui_widget(handle)),
        (double) fraction
    );
}

static inline cy_int cy_ui_popover(void)
{
    return cy_ui_register(gtk_popover_new());
}

static inline void cy_ui_popover_set_child(cy_int popover, cy_int child)
{
    gtk_popover_set_child(
        GTK_POPOVER(cy_ui_widget(popover)),
        cy_ui_widget(child)
    );
}

static inline cy_int cy_ui_menu_button(const char *label)
{
    GtkWidget *button = gtk_menu_button_new();

    gtk_menu_button_set_label(GTK_MENU_BUTTON(button), label);

    return cy_ui_register(button);
}

static inline void cy_ui_menu_button_set_label(cy_int button, const char *label)
{
    gtk_menu_button_set_label(GTK_MENU_BUTTON(cy_ui_widget(button)), label);
}

static inline void cy_ui_menu_button_set_popover(cy_int button, cy_int popover)
{
    gtk_menu_button_set_popover(
        GTK_MENU_BUTTON(cy_ui_widget(button)),
        cy_ui_widget(popover)
    );
}

static inline void cy_ui_menu_button_popup(cy_int button)
{
    GtkWidget *widget = cy_ui_widget(button);

    if (gtk_widget_get_root(widget) == NULL) {
        cy_ui_error("menu-button doit être attaché à une fenêtre avant popup()");
    }

    gtk_menu_button_popup(GTK_MENU_BUTTON(widget));
}

static inline void cy_ui_menu_button_popdown(cy_int button)
{
    GtkWidget *widget = cy_ui_widget(button);

    if (gtk_widget_get_root(widget) == NULL) {
        return;
    }

    gtk_menu_button_popdown(GTK_MENU_BUTTON(widget));
}

static inline cy_int cy_ui_separator(cy_int vertical)
{
    return cy_ui_register(
        gtk_separator_new(
            vertical ? GTK_ORIENTATION_VERTICAL : GTK_ORIENTATION_HORIZONTAL
        )
    );
}

static inline void cy_ui_add_class(cy_int handle, const char *name)
{
    if (name == NULL || name[0] == '\0') {
        return;
    }

    gtk_widget_add_css_class(cy_ui_widget(handle), name);
}

static inline void cy_ui_set_tooltip(cy_int handle, const char *text)
{
    gtk_widget_set_tooltip_text(cy_ui_widget(handle), text);
}

static inline void cy_ui_set_sensitive(cy_int handle, bool sensitive)
{
    gtk_widget_set_sensitive(cy_ui_widget(handle), sensitive);
}

static inline void cy_ui_add_css(const char *css)
{
    if (!cy_ui_initialized) {
        cy_ui_error("appelez ui_init() avant ui_add_css()");
    }

    if (css == NULL || css[0] == '\0') {
        return;
    }

    GdkDisplay *display = gdk_display_get_default();

    if (display == NULL) {
        return;
    }

    GtkCssProvider *provider = gtk_css_provider_new();

#if GTK_CHECK_VERSION(4, 12, 0)
    gtk_css_provider_load_from_string(provider, css);
#else
    gtk_css_provider_load_from_data(provider, css, -1);
#endif

    gtk_style_context_add_provider_for_display(
        display,
        GTK_STYLE_PROVIDER(provider),
        GTK_STYLE_PROVIDER_PRIORITY_APPLICATION
    );

    g_object_unref(provider);
}

static inline void cy_ui_set_name(cy_int handle, const char *name)
{
    gtk_widget_set_name(cy_ui_widget(handle), name);
}

static inline void cy_ui_set_size(cy_int handle, cy_int width, cy_int height)
{
    gtk_widget_set_size_request(
        cy_ui_widget(handle),
        (int) width,
        (int) height
    );
}

static inline cy_int cy_ui_image(const char *path)
{
    return cy_ui_register(gtk_image_new_from_file(path));
}

static inline cy_int cy_ui_scrolled(void)
{
    return cy_ui_register(gtk_scrolled_window_new());
}

static inline void cy_ui_scrolled_set_child(cy_int parent, cy_int child)
{
    gtk_scrolled_window_set_child(
        GTK_SCROLLED_WINDOW(cy_ui_widget(parent)),
        cy_ui_widget(child)
    );
}

static inline cy_int cy_ui_string_list(void)
{
    return cy_ui_register_model(G_OBJECT(gtk_string_list_new(NULL)));
}

static inline void cy_ui_string_list_append(cy_int model, const char *value)
{
    gtk_string_list_append(
        GTK_STRING_LIST(cy_ui_model(model)),
        value == NULL ? "" : value
    );
}

static inline cy_int cy_ui_string_list_count(cy_int model)
{
    return (cy_int) g_list_model_get_n_items(G_LIST_MODEL(cy_ui_model(model)));
}

static inline const char *cy_ui_string_list_item(cy_int model, cy_int index)
{
    const char *value = gtk_string_list_get_string(
        GTK_STRING_LIST(cy_ui_model(model)),
        (guint) index
    );

    return cy_strdup(value == NULL ? "" : value);
}

static inline cy_int cy_ui_drop_down(cy_int model)
{
    return cy_ui_register(
        gtk_drop_down_new(G_LIST_MODEL(cy_ui_model(model)), NULL)
    );
}

static inline cy_int cy_ui_drop_down_selected(cy_int handle)
{
    return (cy_int) gtk_drop_down_get_selected(
        GTK_DROP_DOWN(cy_ui_widget(handle))
    );
}

static inline void cy_ui_set_drop_down_selected(cy_int handle, cy_int index)
{
    gtk_drop_down_set_selected(
        GTK_DROP_DOWN(cy_ui_widget(handle)),
        (guint) index
    );
}

static inline const char *cy_ui_drop_down_text(cy_int handle)
{
    GtkDropDown *dropdown = GTK_DROP_DOWN(cy_ui_widget(handle));
    guint index = gtk_drop_down_get_selected(dropdown);

    if (index == GTK_INVALID_LIST_POSITION) {
        return "";
    }

    GObject *item = g_list_model_get_item(
        gtk_drop_down_get_model(dropdown),
        index
    );

    if (item == NULL) {
        return "";
    }

    const char *text = "";
    const char *copy = "";

    if (GTK_IS_STRING_OBJECT(item)) {
        text = gtk_string_object_get_string(GTK_STRING_OBJECT(item));
        copy = cy_strdup(text == NULL ? "" : text);
    }

    g_object_unref(item);

    return copy;
}

static inline cy_int cy_ui_list_box(void)
{
    return cy_ui_register(gtk_list_box_new());
}

static inline void cy_ui_list_box_append(cy_int list, cy_int child)
{
    GtkWidget *widget = cy_ui_widget(child);

    if (!GTK_IS_LIST_BOX_ROW(widget)) {
        GtkWidget *row = gtk_list_box_row_new();
        gtk_list_box_row_set_child(GTK_LIST_BOX_ROW(row), widget);
        widget = row;
    }

    gtk_list_box_append(GTK_LIST_BOX(cy_ui_widget(list)), widget);
}

static inline cy_int cy_ui_list_box_selected(cy_int list)
{
    GtkListBoxRow *row = gtk_list_box_get_selected_row(
        GTK_LIST_BOX(cy_ui_widget(list))
    );

    return row == NULL ? -1 : (cy_int) gtk_list_box_row_get_index(row);
}

static inline void cy_ui_list_box_select(cy_int list, cy_int index)
{
    GtkListBoxRow *row = gtk_list_box_get_row_at_index(
        GTK_LIST_BOX(cy_ui_widget(list)),
        (int) index
    );

    gtk_list_box_select_row(GTK_LIST_BOX(cy_ui_widget(list)), row);
}

static inline void cy_ui_list_box_mode(cy_int list, cy_int mode)
{
    GtkSelectionMode selection = GTK_SELECTION_SINGLE;

    if (mode == 1) {
        selection = GTK_SELECTION_NONE;
    } else if (mode == 2) {
        selection = GTK_SELECTION_MULTIPLE;
    }

    gtk_list_box_set_selection_mode(
        GTK_LIST_BOX(cy_ui_widget(list)),
        selection
    );
}

static inline void cy_ui_list_box_activate(cy_int list, cy_int index)
{
    GtkListBox *box = GTK_LIST_BOX(cy_ui_widget(list));
    GtkListBoxRow *row = gtk_list_box_get_row_at_index(box, (int) index);

    if (row != NULL) {
        g_signal_emit_by_name(box, "row-activated", row);
    }
}

static inline void cy_ui_append(cy_int parent, cy_int child)
{
    GtkWidget *widget = cy_ui_widget(parent);

    if (GTK_IS_LIST_BOX(widget)) {
        cy_ui_list_box_append(parent, child);
        return;
    }

    gtk_box_append(GTK_BOX(widget), cy_ui_widget(child));
}

static inline void cy_ui_set_child(cy_int parent, cy_int child)
{
    gtk_window_set_child(GTK_WINDOW(cy_ui_widget(parent)), cy_ui_widget(child));
}

static inline void cy_ui_present(cy_int window)
{
    gtk_window_present(GTK_WINDOW(cy_ui_widget(window)));
}

static inline void cy_ui_on_click(cy_int button, GCallback callback, gpointer data)
{
    g_signal_connect(cy_ui_widget(button), "clicked", callback, data);
}

static inline void cy_ui_click(cy_int button)
{
    g_signal_emit_by_name(cy_ui_widget(button), "clicked");
}

static inline void cy_ui_on_activate(cy_int entry, GCallback callback, gpointer data)
{
    g_signal_connect(cy_ui_widget(entry), "activate", callback, data);
}

static inline void cy_ui_after(cy_int milliseconds, GSourceFunc callback, gpointer data)
{
    g_timeout_add((guint) milliseconds, callback, data);
}

static inline void cy_ui_closure_check(void)
{
    if (cy_exception_pending()) {
        fprintf(
            stderr,
            "cyonima: exception non capturée dans un callback UI : %s\n",
            cy_exception_message()
        );
        exit(1);
    }
}

static inline void cy_ui_call_closure(CyClosure *closure)
{
    ((void (*)(void *)) closure->invoke)(closure);
    cy_ui_closure_check();
}

static inline void cy_ui_call_closure_bool(CyClosure *closure, bool value)
{
    if (closure->arity >= 1) {
        ((void (*)(void *, bool)) closure->invoke)(closure, value);
    } else {
        ((void (*)(void *)) closure->invoke)(closure);
    }

    cy_ui_closure_check();
}

static inline void cy_ui_call_closure_int(CyClosure *closure, cy_int value)
{
    if (closure->arity >= 1) {
        ((void (*)(void *, cy_int)) closure->invoke)(closure, value);
    } else {
        ((void (*)(void *)) closure->invoke)(closure);
    }

    cy_ui_closure_check();
}

static inline void cy_ui_call_closure_string(CyClosure *closure, const char *value)
{
    if (closure->arity >= 1) {
        ((void (*)(void *, const char *)) closure->invoke)(closure, value);
    } else {
        ((void (*)(void *)) closure->invoke)(closure);
    }

    cy_ui_closure_check();
}

static inline void cy_ui_call_closure_float(CyClosure *closure, cy_float value)
{
    if (closure->arity >= 1) {
        ((void (*)(void *, cy_float)) closure->invoke)(closure, value);
    } else {
        ((void (*)(void *)) closure->invoke)(closure);
    }

    cy_ui_closure_check();
}

static inline void cy_ui_closure_click(GtkWidget *widget, gpointer data)
{
    (void) widget;
    cy_ui_call_closure((CyClosure *) data);
}

static inline void cy_ui_closure_activate(GtkWidget *widget, gpointer data)
{
    CyClosure *closure = (CyClosure *) data;

    if (closure->arity >= 1) {
        const char *text = gtk_editable_get_text(GTK_EDITABLE(widget));
        cy_ui_call_closure_string(closure, text == NULL ? "" : text);
        return;
    }

    cy_ui_call_closure(closure);
}

static inline void cy_ui_closure_entry_changed(GtkWidget *widget, gpointer data)
{
    CyClosure *closure = (CyClosure *) data;

    if (closure->arity >= 1) {
        const char *text = gtk_editable_get_text(GTK_EDITABLE(widget));
        cy_ui_call_closure_string(closure, text == NULL ? "" : text);
        return;
    }

    cy_ui_call_closure(closure);
}

static inline void cy_ui_closure_toggle(GtkWidget *widget, gpointer data)
{
    CyClosure *closure = (CyClosure *) data;
    cy_ui_call_closure_bool(
        closure,
        gtk_check_button_get_active(GTK_CHECK_BUTTON(widget))
    );
}

static inline void cy_ui_closure_drop_down(
    GObject *object,
    GParamSpec *pspec,
    gpointer data
) {
    (void) pspec;
    CyClosure *closure = (CyClosure *) data;
    GtkDropDown *dropdown = GTK_DROP_DOWN(object);

    if (closure->arity >= 1 && closure->param_kind == 3) {
        guint index = gtk_drop_down_get_selected(dropdown);
        const char *text = "";

        if (index != GTK_INVALID_LIST_POSITION) {
            GObject *item = g_list_model_get_item(
                gtk_drop_down_get_model(dropdown),
                index
            );

            if (item != NULL) {
                if (GTK_IS_STRING_OBJECT(item)) {
                    const char *value = gtk_string_object_get_string(
                        GTK_STRING_OBJECT(item)
                    );
                    text = value == NULL ? "" : value;
                }

                g_object_unref(item);
            }
        }

        cy_ui_call_closure_string(closure, text);
        return;
    }

    cy_ui_call_closure_int(
        closure,
        (cy_int) gtk_drop_down_get_selected(dropdown)
    );
}

static inline void cy_ui_closure_row_activated(
    GtkListBox *box,
    GtkListBoxRow *row,
    gpointer data
) {
    (void) box;
    cy_int index = row == NULL ? -1 : (cy_int) gtk_list_box_row_get_index(row);
    cy_ui_call_closure_int((CyClosure *) data, index);
}

static inline gboolean cy_ui_closure_timer(gpointer data)
{
    cy_ui_call_closure((CyClosure *) data);

    return G_SOURCE_REMOVE;
}

static inline void cy_ui_on_click_closure(cy_int button, CyClosure *closure)
{
    cy_add_root(closure);
    g_signal_connect(
        cy_ui_widget(button),
        "clicked",
        G_CALLBACK(cy_ui_closure_click),
        closure
    );
}

static inline void cy_ui_on_activate_closure(cy_int entry, CyClosure *closure)
{
    cy_add_root(closure);
    g_signal_connect(
        cy_ui_widget(entry),
        "activate",
        G_CALLBACK(cy_ui_closure_activate),
        closure
    );
}

static inline void cy_ui_on_entry_changed_closure(cy_int entry, CyClosure *closure)
{
    cy_add_root(closure);
    g_signal_connect(
        cy_ui_widget(entry),
        "changed",
        G_CALLBACK(cy_ui_closure_entry_changed),
        closure
    );
}

static inline void cy_ui_on_toggle_closure(cy_int handle, CyClosure *closure)
{
    cy_add_root(closure);
    g_signal_connect(
        cy_ui_widget(handle),
        "toggled",
        G_CALLBACK(cy_ui_closure_toggle),
        closure
    );
}

static inline void cy_ui_on_drop_down_change_closure(cy_int handle, CyClosure *closure)
{
    cy_add_root(closure);
    g_signal_connect(
        cy_ui_widget(handle),
        "notify::selected",
        G_CALLBACK(cy_ui_closure_drop_down),
        closure
    );
}

static inline void cy_ui_on_row_activated_closure(cy_int list, CyClosure *closure)
{
    cy_add_root(closure);
    g_signal_connect(
        cy_ui_widget(list),
        "row-activated",
        G_CALLBACK(cy_ui_closure_row_activated),
        closure
    );
}

static inline void cy_ui_list_view_setup(
    GtkSignalListItemFactory *factory,
    GtkListItem *item,
    gpointer data
) {
    (void) factory;
    (void) data;

    GtkWidget *label = gtk_label_new("");
    gtk_widget_add_css_class(label, "list-row");
    gtk_list_item_set_child(item, label);
}

static inline void cy_ui_list_view_bind(
    GtkSignalListItemFactory *factory,
    GtkListItem *item,
    gpointer data
) {
    (void) factory;
    (void) data;

    GtkWidget *label = gtk_list_item_get_child(item);
    GObject *object = G_OBJECT(gtk_list_item_get_item(item));

    if (label == NULL || object == NULL || !GTK_IS_STRING_OBJECT(object)) {
        return;
    }

    const char *text = gtk_string_object_get_string(GTK_STRING_OBJECT(object));
    gtk_label_set_text(GTK_LABEL(label), text == NULL ? "" : text);
}

static inline cy_int cy_ui_list_view(cy_int model, cy_int selected)
{
    GtkSingleSelection *selection = gtk_single_selection_new(
        G_LIST_MODEL(cy_ui_model(model))
    );
    gtk_single_selection_set_selected(selection, (guint) selected);

    GtkListItemFactory *factory = gtk_signal_list_item_factory_new();
    g_signal_connect(
        factory,
        "setup",
        G_CALLBACK(cy_ui_list_view_setup),
        NULL
    );
    g_signal_connect(
        factory,
        "bind",
        G_CALLBACK(cy_ui_list_view_bind),
        NULL
    );

    GtkWidget *view = gtk_list_view_new(
        GTK_SELECTION_MODEL(selection),
        factory
    );
    gtk_list_view_set_single_click_activate(GTK_LIST_VIEW(view), TRUE);
    g_object_set_data(G_OBJECT(view), "cyonima-selection", selection);

    return cy_ui_register(view);
}

static inline GtkSingleSelection *cy_ui_list_view_selection(cy_int handle)
{
    return (GtkSingleSelection *) g_object_get_data(
        G_OBJECT(cy_ui_widget(handle)),
        "cyonima-selection"
    );
}

static inline cy_int cy_ui_list_view_selected(cy_int handle)
{
    GtkSingleSelection *selection = cy_ui_list_view_selection(handle);

    if (selection == NULL) {
        return -1;
    }

    guint index = gtk_single_selection_get_selected(selection);

    return index == GTK_INVALID_LIST_POSITION ? -1 : (cy_int) index;
}

static inline void cy_ui_list_view_select(cy_int handle, cy_int index)
{
    GtkSingleSelection *selection = cy_ui_list_view_selection(handle);

    if (selection != NULL) {
        gtk_single_selection_set_selected(selection, (guint) index);
    }
}

static inline void cy_ui_list_view_set_single_click(cy_int handle, bool single)
{
    gtk_list_view_set_single_click_activate(
        GTK_LIST_VIEW(cy_ui_widget(handle)),
        single
    );
}

static inline void cy_ui_list_view_activated(
    GtkListView *view,
    guint position,
    gpointer data
) {
    (void) view;
    cy_ui_call_closure_int((CyClosure *) data, (cy_int) position);
}

static inline void cy_ui_on_list_view_activated_closure(
    cy_int view,
    CyClosure *closure
) {
    cy_add_root(closure);
    g_signal_connect(
        cy_ui_widget(view),
        "activate",
        G_CALLBACK(cy_ui_list_view_activated),
        closure
    );
}

static inline void cy_ui_list_view_activate(cy_int view, cy_int index)
{
    g_signal_emit_by_name(
        cy_ui_widget(view),
        "activate",
        (guint) index
    );
}

static inline void cy_ui_string_list_changed(
    GListModel *model,
    guint position,
    guint removed,
    guint added,
    gpointer data
) {
    (void) model;
    (void) removed;
    (void) added;
    cy_ui_call_closure_int((CyClosure *) data, (cy_int) position);
}

static inline void cy_ui_string_list_on_changed(
    cy_int model,
    CyClosure *closure
) {
    cy_add_root(closure);
    g_signal_connect(
        cy_ui_model(model),
        "items-changed",
        G_CALLBACK(cy_ui_string_list_changed),
        closure
    );
}

static inline void cy_ui_menu_activated(
    GSimpleAction *action,
    GVariant *parameter,
    gpointer data
) {
    (void) action;
    (void) parameter;
    cy_ui_call_closure((CyClosure *) data);
}

static inline cy_int cy_ui_menu_bar(cy_int root)
{
    GtkWidget *bar = gtk_popover_menu_bar_new_from_model(
        G_MENU_MODEL(cy_ui_menu_model(root))
    );

    gtk_widget_insert_action_group(
        bar,
        "cymenu",
        G_ACTION_GROUP(cy_ui_menu_actions())
    );

    return cy_ui_register(bar);
}

static inline void cy_ui_menu_action_name(
    int index,
    char *name,
    size_t nameSize,
    char *action,
    size_t actionSize
) {
    snprintf(name, nameSize, "item%d", index);
    snprintf(action, actionSize, "cymenu.%s", name);
}

static inline void cy_ui_menu_item_attributes(
    GMenuItem *item,
    const char *accelerator,
    const char *icon
) {
    if (accelerator != NULL && accelerator[0] != '\0') {
        g_menu_item_set_attribute(item, "accel", "s", accelerator);
    }

    if (icon != NULL && icon[0] != '\0') {
        GError *error = NULL;
        GIcon *gicon = g_icon_new_for_string(icon, &error);

        if (gicon != NULL) {
            g_menu_item_set_icon(item, gicon);
            g_object_unref(gicon);
        }

        if (error != NULL) {
            g_error_free(error);
        }
    }
}

static inline cy_int cy_ui_menu_add_item_ex(
    cy_int menu,
    const char *label,
    const char *accelerator,
    const char *icon,
    CyClosure *closure
) {
    GSimpleActionGroup *group = cy_ui_menu_actions();
    int index = cy_ui_menu_action_count++;
    char name[32];
    char action[64];

    cy_ui_menu_action_name(index, name, sizeof(name), action, sizeof(action));

    GSimpleAction *simple = g_simple_action_new(name, NULL);
    cy_add_root(closure);
    g_signal_connect(
        simple,
        "activate",
        G_CALLBACK(cy_ui_menu_activated),
        closure
    );
    g_action_map_add_action(G_ACTION_MAP(group), G_ACTION(simple));
    g_object_unref(simple);

    GMenuItem *item = g_menu_item_new(label, action);
    cy_ui_menu_item_attributes(item, accelerator, icon);
    g_menu_append_item(cy_ui_menu_model(menu), item);

    return (cy_int) index;
}

static inline cy_int cy_ui_menu_add_item(
    cy_int menu,
    const char *label,
    CyClosure *closure
) {
    return cy_ui_menu_add_item_ex(menu, label, NULL, NULL, closure);
}

static inline void cy_ui_menu_check_changed(
    GSimpleAction *action,
    GVariant *value,
    gpointer data
) {
    g_simple_action_set_state(action, value);
    cy_ui_call_closure_bool((CyClosure *) data, g_variant_get_boolean(value));
}

static inline cy_int cy_ui_menu_add_check_item(
    cy_int menu,
    const char *label,
    bool checked,
    const char *accelerator,
    const char *icon,
    CyClosure *closure
) {
    GSimpleActionGroup *group = cy_ui_menu_actions();
    int index = cy_ui_menu_action_count++;
    char name[32];
    char action[64];

    cy_ui_menu_action_name(index, name, sizeof(name), action, sizeof(action));

    GSimpleAction *simple = g_simple_action_new_stateful(
        name,
        G_VARIANT_TYPE_BOOLEAN,
        g_variant_new_boolean(checked)
    );
    cy_add_root(closure);
    g_signal_connect(
        simple,
        "change-state",
        G_CALLBACK(cy_ui_menu_check_changed),
        closure
    );
    g_action_map_add_action(G_ACTION_MAP(group), G_ACTION(simple));
    g_object_unref(simple);

    GMenuItem *item = g_menu_item_new(label, action);
    g_menu_item_set_attribute_value(
        item,
        "toggle",
        g_variant_new_boolean(TRUE)
    );
    cy_ui_menu_item_attributes(item, accelerator, icon);
    g_menu_append_item(cy_ui_menu_model(menu), item);

    return (cy_int) index;
}

static inline void cy_ui_menu_radio_apply(
    CyUiRadioItem *item,
    GAction *self
) {
    g_simple_action_set_state(
        G_SIMPLE_ACTION(self),
        g_variant_new_string(item->value)
    );

    for (int index = 0; index < item->group->count; index++) {
        GAction *other = item->group->entries[index].action;

        if (other != self) {
            g_simple_action_set_state(
                G_SIMPLE_ACTION(other),
                g_variant_new_string("")
            );
        }
    }

    CyClosure *closure = item->closure;

    if (closure->arity >= 1 && closure->param_kind == 3) {
        cy_ui_call_closure_string(closure, item->value);
    } else {
        cy_ui_call_closure(closure);
    }
}

static inline void cy_ui_menu_radio_changed(
    GSimpleAction *action,
    GVariant *value,
    gpointer data
) {
    (void) value;
    cy_ui_menu_radio_apply((CyUiRadioItem *) data, G_ACTION(action));
}

static inline cy_int cy_ui_menu_add_radio_item(
    cy_int menu,
    const char *groupName,
    const char *label,
    const char *value,
    bool checked,
    const char *accelerator,
    const char *icon,
    CyClosure *closure
) {
    CyUiRadioGroup *group = cy_ui_radio_group(groupName);
    GSimpleActionGroup *actions = cy_ui_menu_actions();
    int index = cy_ui_menu_action_count++;
    char name[32];
    char action[64];

    cy_ui_menu_action_name(index, name, sizeof(name), action, sizeof(action));

    GSimpleAction *simple = g_simple_action_new_stateful(
        name,
        G_VARIANT_TYPE_STRING,
        g_variant_new_string(checked ? value : "")
    );

    CyUiRadioItem *item = (CyUiRadioItem *) malloc(sizeof(CyUiRadioItem));

    if (item == NULL) {
        cy_ui_error("allocation d’un item radio impossible");
    }

    item->group = group;
    item->value = g_strdup(value);
    item->closure = closure;

    if (checked) {
        for (int existing = 0; existing < group->count; existing++) {
            g_simple_action_set_state(
                G_SIMPLE_ACTION(group->entries[existing].action),
                g_variant_new_string("")
            );
        }
    }

    cy_add_root(closure);
    g_object_set_data(G_OBJECT(simple), "cyonima-radio", item);
    g_signal_connect(
        simple,
        "change-state",
        G_CALLBACK(cy_ui_menu_radio_changed),
        item
    );
    g_action_map_add_action(G_ACTION_MAP(actions), G_ACTION(simple));
    cy_ui_radio_group_add(group, G_ACTION(simple), value);
    g_object_unref(simple);

    GMenuItem *menuItem = g_menu_item_new(label, NULL);
    g_menu_item_set_action_and_target_value(
        menuItem,
        action,
        g_variant_new_string(value)
    );
    g_menu_item_set_attribute_value(
        menuItem,
        "radio",
        g_variant_new_boolean(TRUE)
    );
    cy_ui_menu_item_attributes(menuItem, accelerator, icon);
    g_menu_append_item(cy_ui_menu_model(menu), menuItem);

    return (cy_int) index;
}

static inline void cy_ui_menu_select_radio(cy_int index)
{
    char name[32];
    char action[64];

    cy_ui_menu_action_name(index, name, sizeof(name), action, sizeof(action));

    GAction *target = g_action_map_lookup_action(
        G_ACTION_MAP(cy_ui_menu_actions()),
        name
    );

    if (target == NULL) {
        return;
    }

    CyUiRadioItem *item = g_object_get_data(
        G_OBJECT(target),
        "cyonima-radio"
    );

    if (item != NULL) {
        cy_ui_menu_radio_apply(item, target);
    }
}

static inline void cy_ui_menu_set_enabled(cy_int index, bool enabled)
{
    char name[32];
    char action[64];

    cy_ui_menu_action_name(index, name, sizeof(name), action, sizeof(action));

    GAction *target = g_action_map_lookup_action(
        G_ACTION_MAP(cy_ui_menu_actions()),
        name
    );

    if (target != NULL) {
        g_simple_action_set_enabled(G_SIMPLE_ACTION(target), enabled);
    }
}

static inline bool cy_ui_menu_is_enabled(cy_int index)
{
    char name[32];
    char action[64];

    cy_ui_menu_action_name(index, name, sizeof(name), action, sizeof(action));

    GAction *target = g_action_map_lookup_action(
        G_ACTION_MAP(cy_ui_menu_actions()),
        name
    );

    return target != NULL && g_action_get_enabled(target);
}

static inline void cy_ui_menu_set_check(cy_int index, bool checked)
{
    char name[32];
    char action[64];

    cy_ui_menu_action_name(index, name, sizeof(name), action, sizeof(action));

    GAction *target = g_action_map_lookup_action(
        G_ACTION_MAP(cy_ui_menu_actions()),
        name
    );

    if (target != NULL) {
        g_action_change_state(target, g_variant_new_boolean(checked));
    }
}

static inline void cy_ui_menu_activate(cy_int index)
{
    char name[32];

    snprintf(name, sizeof(name), "item%d", (int) index);
    g_action_group_activate_action(
        G_ACTION_GROUP(cy_ui_menu_actions()),
        name,
        NULL
    );
}

static inline void cy_ui_menu_add_separator(cy_int menu)
{
    g_menu_append(cy_ui_menu_model(menu), NULL, NULL);
}

static inline void cy_ui_menu_add_submenu(
    cy_int parent,
    const char *label,
    cy_int child
) {
    g_menu_append_submenu(
        cy_ui_menu_model(parent),
        label,
        G_MENU_MODEL(cy_ui_menu_model(child))
    );
}

static inline gboolean cy_ui_shortcut_activated(
    GtkWidget *widget,
    GVariant *arguments,
    gpointer data
) {
    (void) widget;
    (void) arguments;
    cy_ui_call_closure((CyClosure *) data);

    return TRUE;
}

static inline void cy_ui_shortcut(
    cy_int window,
    const char *accelerator,
    CyClosure *closure
) {
    GtkShortcutTrigger *trigger = gtk_shortcut_trigger_parse_string(accelerator);

    if (trigger == NULL) {
        cy_ui_error("raccourci clavier invalide");
    }

    cy_add_root(closure);

    GtkShortcutAction *action = gtk_callback_action_new(
        cy_ui_shortcut_activated,
        closure,
        NULL
    );
    GtkShortcut *shortcut = gtk_shortcut_new(trigger, action);
    GtkEventController *controller = gtk_shortcut_controller_new();

    gtk_shortcut_controller_add_shortcut(
        GTK_SHORTCUT_CONTROLLER(controller),
        shortcut
    );
    gtk_widget_add_controller(cy_ui_widget(window), controller);
}

static inline void cy_ui_after_closure(cy_int milliseconds, CyClosure *closure)
{
    cy_add_root(closure);
    g_timeout_add((guint) milliseconds, cy_ui_closure_timer, closure);
}

static inline void cy_ui_set_text(cy_int label, const char *text)
{
    gtk_label_set_text(GTK_LABEL(cy_ui_widget(label)), text);
}

static inline const char *cy_ui_label_text(cy_int label)
{
    const char *text = gtk_label_get_text(GTK_LABEL(cy_ui_widget(label)));

    return cy_strdup(text == NULL ? "" : text);
}

static inline const char *cy_ui_entry_text(cy_int entry)
{
    const char *text = gtk_editable_get_text(GTK_EDITABLE(cy_ui_widget(entry)));

    return cy_strdup(text == NULL ? "" : text);
}

static inline void cy_ui_entry_set_text(cy_int entry, const char *text)
{
    gtk_editable_set_text(
        GTK_EDITABLE(cy_ui_widget(entry)),
        text == NULL ? "" : text
    );
}

static inline void cy_ui_activate_entry(cy_int entry)
{
    g_signal_emit_by_name(cy_ui_widget(entry), "activate");
}

static inline void cy_ui_set_visible(cy_int handle, bool visible)
{
    gtk_widget_set_visible(cy_ui_widget(handle), visible);
}

/* -------------------------------------------------------------------------
 * Dialogues fichiers, presse-papiers et notifications.
 * ---------------------------------------------------------------------- */

typedef enum {
    CY_UI_FILE_OPEN = 0,
    CY_UI_FILE_SAVE = 1,
    CY_UI_FILE_FOLDER = 2
} CyUiFileKind;

typedef struct {
    CyClosure *closure;
    GtkFileDialog *dialog;
    CyUiFileKind kind;
} CyUiFileRequest;

static inline void cy_ui_file_finished(
    GObject *source,
    GAsyncResult *result,
    gpointer user_data
)
{
    CyUiFileRequest *request = (CyUiFileRequest *) user_data;
    GError *error = NULL;
    GFile *file = NULL;

    switch (request->kind) {
        case CY_UI_FILE_SAVE:
            file = gtk_file_dialog_save_finish(
                GTK_FILE_DIALOG(source),
                result,
                &error
            );
            break;
        case CY_UI_FILE_FOLDER:
            file = gtk_file_dialog_select_folder_finish(
                GTK_FILE_DIALOG(source),
                result,
                &error
            );
            break;
        default:
            file = gtk_file_dialog_open_finish(
                GTK_FILE_DIALOG(source),
                result,
                &error
            );
            break;
    }

    if (file != NULL) {
        char *path = g_file_get_path(file);

        if (path != NULL) {
            cy_ui_call_closure_string(request->closure, path);
            g_free(path);
        }

        g_object_unref(file);
    }

    if (error != NULL) {
        g_error_free(error);
    }

    g_object_unref(request->dialog);
    g_free(request);
}

static inline void cy_ui_file_dialog_filtered(
    CyUiFileKind kind,
    const char *title,
    const char *default_name,
    const char *filter_name,
    const char *patterns,
    CyClosure *closure
)
{
    if (!cy_ui_initialized) {
        cy_ui_error("appelez ui_init() avant un dialogue fichier");
    }

    GtkFileDialog *dialog = gtk_file_dialog_new();
    gtk_file_dialog_set_title(dialog, title == NULL ? "" : title);
    gtk_file_dialog_set_modal(dialog, TRUE);

    if (default_name != NULL && *default_name != '\0') {
        gtk_file_dialog_set_initial_name(dialog, default_name);
    }

    if (filter_name != NULL && *filter_name != '\0'
        && patterns != NULL && *patterns != '\0') {
        GtkFileFilter *filter = gtk_file_filter_new();
        gtk_file_filter_set_name(filter, filter_name);
        char *copy = g_strdup(patterns);
        char *token = strtok(copy, ";,");

        while (token != NULL) {
            char *pattern = g_strstrip(token);

            if (*pattern != '\0') {
                gtk_file_filter_add_pattern(filter, pattern);
            }

            token = strtok(NULL, ";,");
        }

        g_free(copy);
        GListStore *store = g_list_store_new(GTK_TYPE_FILE_FILTER);
        g_list_store_append(store, filter);
        gtk_file_dialog_set_filters(dialog, G_LIST_MODEL(store));
        gtk_file_dialog_set_default_filter(dialog, filter);
        g_object_unref(store);
        g_object_unref(filter);
    }

    CyUiFileRequest *request = g_new0(CyUiFileRequest, 1);
    request->closure = closure;
    request->dialog = dialog;
    request->kind = kind;
    cy_add_root(closure);

    GtkWindow *parent = cy_ui_primary_window == NULL
        ? NULL
        : GTK_WINDOW(cy_ui_primary_window);

    switch (kind) {
        case CY_UI_FILE_SAVE:
            gtk_file_dialog_save(dialog, parent, NULL, cy_ui_file_finished, request);
            break;
        case CY_UI_FILE_FOLDER:
            gtk_file_dialog_select_folder(
                dialog,
                parent,
                NULL,
                cy_ui_file_finished,
                request
            );
            break;
        default:
            gtk_file_dialog_open(dialog, parent, NULL, cy_ui_file_finished, request);
            break;
    }
}

static inline void cy_ui_open_file(const char *title, CyClosure *closure)
{
    cy_ui_file_dialog_filtered(
        CY_UI_FILE_OPEN,
        title,
        NULL,
        NULL,
        NULL,
        closure
    );
}

static inline void cy_ui_open_file_filtered(
    const char *title,
    const char *filter_name,
    const char *patterns,
    CyClosure *closure
)
{
    cy_ui_file_dialog_filtered(
        CY_UI_FILE_OPEN,
        title,
        NULL,
        filter_name,
        patterns,
        closure
    );
}

static inline void cy_ui_save_file(
    const char *title,
    const char *default_name,
    CyClosure *closure
)
{
    cy_ui_file_dialog_filtered(
        CY_UI_FILE_SAVE,
        title,
        default_name,
        NULL,
        NULL,
        closure
    );
}

static inline void cy_ui_save_file_filtered(
    const char *title,
    const char *default_name,
    const char *filter_name,
    const char *patterns,
    CyClosure *closure
)
{
    cy_ui_file_dialog_filtered(
        CY_UI_FILE_SAVE,
        title,
        default_name,
        filter_name,
        patterns,
        closure
    );
}

static inline void cy_ui_select_folder(const char *title, CyClosure *closure)
{
    cy_ui_file_dialog_filtered(
        CY_UI_FILE_FOLDER,
        title,
        NULL,
        NULL,
        NULL,
        closure
    );
}

typedef struct {
    CyClosure *closure;
} CyUiClipboardRequest;

static inline void cy_ui_clipboard_finished(
    GObject *source,
    GAsyncResult *result,
    gpointer user_data
)
{
    CyUiClipboardRequest *request = (CyUiClipboardRequest *) user_data;
    char *text = gdk_clipboard_read_text_finish(
        GDK_CLIPBOARD(source),
        result,
        NULL
    );

    cy_ui_call_closure_string(request->closure, text == NULL ? "" : text);
    g_free(text);
    g_free(request);
}

static inline void cy_ui_clipboard_set(const char *text)
{
    GdkDisplay *display = gdk_display_get_default();

    if (display == NULL) {
        return;
    }

    GdkClipboard *clipboard = gdk_display_get_clipboard(display);

    if (clipboard != NULL) {
        gdk_clipboard_set_text(clipboard, text == NULL ? "" : text);
    }
}

static inline void cy_ui_clipboard_get(CyClosure *closure)
{
    GdkDisplay *display = gdk_display_get_default();

    if (display == NULL) {
        return;
    }

    GdkClipboard *clipboard = gdk_display_get_clipboard(display);

    if (clipboard == NULL) {
        return;
    }

    CyUiClipboardRequest *request = g_new0(CyUiClipboardRequest, 1);
    request->closure = closure;
    cy_add_root(closure);
    gdk_clipboard_read_text_async(
        clipboard,
        NULL,
        cy_ui_clipboard_finished,
        request
    );
}

static inline bool cy_ui_export_pdf(const char *path, const char *text)
{
    if (path == NULL || *path == '\0') {
        return false;
    }

    cairo_surface_t *surface = cairo_pdf_surface_create(path, 595.276, 841.89);

    if (surface == NULL || cairo_surface_status(surface) != CAIRO_STATUS_SUCCESS) {
        if (surface != NULL) {
            cairo_surface_destroy(surface);
        }

        return false;
    }

    cairo_t *cr = cairo_create(surface);

    if (cr == NULL || cairo_status(cr) != CAIRO_STATUS_SUCCESS) {
        if (cr != NULL) {
            cairo_destroy(cr);
        }

        cairo_surface_destroy(surface);
        return false;
    }

    cairo_select_font_face(
        cr,
        "sans",
        CAIRO_FONT_SLANT_NORMAL,
        CAIRO_FONT_WEIGHT_NORMAL
    );
    cairo_set_font_size(cr, 11.0);
    cairo_set_source_rgb(cr, 0.1, 0.1, 0.1);

    double y = 61.0;
    const char *cursor = text == NULL ? "" : text;

    while (*cursor != '\0') {
        const char *end = strchr(cursor, '\n');
        size_t length = end == NULL ? strlen(cursor) : (size_t) (end - cursor);
        char *line = g_strndup(cursor, length);
        const char *part = line;

        while (*part != '\0') {
            size_t remaining = strlen(part);
            size_t take = remaining > 90 ? 90 : remaining;

            if (remaining > take) {
                size_t cut = take;

                while (cut > 0 && part[cut] != ' ' && part[cut] != '\t') {
                    cut--;
                }

                if (cut > 0) {
                    take = cut;
                }
            }

            while (take > 0
                && ((unsigned char) part[take] & 0xC0) == 0x80) {
                take--;
            }

            char buffer[256];

            if (take > sizeof(buffer) - 1) {
                take = sizeof(buffer) - 1;
            }

            memcpy(buffer, part, take);
            buffer[take] = '\0';

            if (y > 792.0) {
                cairo_show_page(cr);
                y = 61.0;
            }

            cairo_move_to(cr, 50.0, y);
            cairo_show_text(cr, buffer);
            y += 16.0;

            part += take;

            while (*part == ' ' || *part == '\t') {
                part++;
            }
        }

        g_free(line);

        if (end == NULL) {
            break;
        }

        cursor = end + 1;
    }

    cairo_destroy(cr);
    cairo_surface_destroy(surface);

    return true;
}

#define CY_UI_PRINT_LINES_PER_PAGE 46

static char **cy_ui_print_lines = NULL;
static int cy_ui_print_line_count = 0;
static int cy_ui_print_page_index = 0;

static inline void cy_ui_print_clear_lines(void)
{
    if (cy_ui_print_lines != NULL) {
        for (int index = 0; index < cy_ui_print_line_count; index++) {
            g_free(cy_ui_print_lines[index]);
        }

        g_free(cy_ui_print_lines);
    }

    cy_ui_print_lines = NULL;
    cy_ui_print_line_count = 0;
}

static inline void cy_ui_print_add_line(const char *line)
{
    char **lines = g_realloc(
        cy_ui_print_lines,
        sizeof(char *) * (size_t) (cy_ui_print_line_count + 1)
    );

    if (lines == NULL) {
        return;
    }

    cy_ui_print_lines = lines;
    cy_ui_print_lines[cy_ui_print_line_count++] = g_strdup(
        line == NULL ? "" : line
    );
}

static inline void cy_ui_print_prepare(const char *text)
{
    cy_ui_print_clear_lines();

    const char *cursor = text == NULL ? "" : text;

    while (*cursor != '\0') {
        const char *end = strchr(cursor, '\n');
        size_t length = end == NULL ? strlen(cursor) : (size_t) (end - cursor);
        char *line = g_strndup(cursor, length);
        const char *part = line;

        if (*part == '\0') {
            cy_ui_print_add_line("");
        }

        while (*part != '\0') {
            size_t remaining = strlen(part);
            size_t take = remaining > 90 ? 90 : remaining;

            if (remaining > take) {
                size_t cut = take;

                while (cut > 0 && part[cut] != ' ' && part[cut] != '\t') {
                    cut--;
                }

                if (cut > 0) {
                    take = cut;
                }
            }

            while (take > 0
                && ((unsigned char) part[take] & 0xC0) == 0x80) {
                take--;
            }

            char buffer[256];

            if (take > sizeof(buffer) - 1) {
                take = sizeof(buffer) - 1;
            }

            memcpy(buffer, part, take);
            buffer[take] = '\0';
            cy_ui_print_add_line(buffer);

            part += take;

            while (*part == ' ' || *part == '\t') {
                part++;
            }
        }

        g_free(line);

        if (end == NULL) {
            break;
        }

        cursor = end + 1;
    }
}

static inline void cy_ui_print_begin(
    GtkPrintOperation *operation,
    GtkPrintContext *context,
    gpointer user_data
)
{
    (void) operation;
    (void) context;
    (void) user_data;
    cy_ui_print_page_index = 0;
}

static inline void cy_ui_print_draw_page(
    GtkPrintOperation *operation,
    GtkPrintContext *context,
    gpointer user_data
)
{
    (void) operation;
    (void) user_data;

    cairo_t *cr = gtk_print_context_get_cairo_context(context);

    if (cr == NULL) {
        return;
    }

    cairo_select_font_face(
        cr,
        "sans",
        CAIRO_FONT_SLANT_NORMAL,
        CAIRO_FONT_WEIGHT_NORMAL
    );
    cairo_set_font_size(cr, 11.0);
    cairo_set_source_rgb(cr, 0.0, 0.0, 0.0);

    int page = cy_ui_print_page_index++;

    if (page < 0) {
        page = 0;
    }

    int start = page * CY_UI_PRINT_LINES_PER_PAGE;
    int end = start + CY_UI_PRINT_LINES_PER_PAGE;

    if (end > cy_ui_print_line_count) {
        end = cy_ui_print_line_count;
    }

    double y = 50.0;

    for (int index = start; index < end; index++) {
        cairo_move_to(cr, 50.0, y);
        cairo_show_text(cr, cy_ui_print_lines[index]);
        y += 16.0;
    }
}

static inline bool cy_ui_print(const char *text)
{
    if (!cy_ui_initialized) {
        return false;
    }

    GtkPrintOperation *operation = gtk_print_operation_new();

    if (operation == NULL) {
        return false;
    }

    cy_ui_print_prepare(text);

    int pages = (cy_ui_print_line_count + CY_UI_PRINT_LINES_PER_PAGE - 1)
        / CY_UI_PRINT_LINES_PER_PAGE;

    if (pages < 1) {
        pages = 1;
    }

    gtk_print_operation_set_n_pages(operation, pages);
    gtk_print_operation_set_job_name(operation, "Cyonima");

    cy_ui_print_page_index = 0;
    g_signal_connect(
        operation,
        "begin-print",
        G_CALLBACK(cy_ui_print_begin),
        NULL
    );
    g_signal_connect(
        operation,
        "draw-page",
        G_CALLBACK(cy_ui_print_draw_page),
        NULL
    );

    GtkWindow *parent = cy_ui_primary_window == NULL
        ? NULL
        : GTK_WINDOW(cy_ui_primary_window);
    GError *error = NULL;
    GtkPrintOperationResult result = gtk_print_operation_run(
        operation,
        GTK_PRINT_OPERATION_ACTION_PRINT_DIALOG,
        parent,
        &error
    );

    if (error != NULL) {
        g_error_free(error);
    }

    cy_ui_print_clear_lines();
    g_object_unref(operation);

    return result == GTK_PRINT_OPERATION_RESULT_APPLY;
}

static inline gboolean cy_ui_drop_received(
    GtkDropTarget *target,
    const GValue *value,
    double x,
    double y,
    gpointer data
)
{
    (void) target;
    (void) x;
    (void) y;

    CyClosure *closure = (CyClosure *) data;

    if (!G_VALUE_HOLDS(value, GDK_TYPE_FILE_LIST)) {
        return FALSE;
    }

    GdkFileList *file_list = (GdkFileList *) g_value_get_boxed(value);

    if (file_list == NULL) {
        return FALSE;
    }

    GSList *files = gdk_file_list_get_files(file_list);
    gboolean handled = FALSE;

    for (GSList *item = files; item != NULL; item = item->next) {
        GFile *file = G_FILE(item->data);

        if (file == NULL) {
            continue;
        }

        char *path = g_file_get_path(file);

        if (path != NULL) {
            cy_ui_call_closure_string(closure, path);
            g_free(path);
            handled = TRUE;
        }
    }

    return handled;
}

static inline void cy_ui_on_drop(CyClosure *closure)
{
    if (cy_ui_primary_window == NULL) {
        return;
    }

    GtkDropTarget *target = gtk_drop_target_new(
        GDK_TYPE_FILE_LIST,
        GDK_ACTION_COPY
    );

    if (target == NULL) {
        return;
    }

    cy_add_root(closure);
    g_signal_connect(
        target,
        "drop",
        G_CALLBACK(cy_ui_drop_received),
        closure
    );
    gtk_widget_add_controller(
        cy_ui_primary_window,
        GTK_EVENT_CONTROLLER(target)
    );
}

static inline void cy_ui_notify(const char *title, const char *body)
{
    if (cy_ui_application == NULL) {
        return;
    }

    GNotification *notification = g_notification_new(
        title == NULL ? "" : title
    );

    if (body != NULL && *body != '\0') {
        g_notification_set_body(notification, body);
    }

    g_application_send_notification(
        cy_ui_application,
        NULL,
        notification
    );
    g_object_unref(notification);
}

static inline void cy_ui_quit(void)
{
    if (cy_ui_loop != NULL && g_main_loop_is_running(cy_ui_loop)) {
        g_main_loop_quit(cy_ui_loop);
    }
}

static inline cy_int cy_ui_run(void)
{
    if (cy_ui_loop == NULL) {
        cy_ui_error("appelez ui_init() avant ui_run()");
    }

    if (!g_main_loop_is_running(cy_ui_loop)) {
        g_main_loop_run(cy_ui_loop);
    }

    return 0;
}

/* -------------------------------------------------------------------------
 * Couche jeu 2D : DrawingArea + Cairo, boucle à 60 Hz, clavier/souris.
 * ---------------------------------------------------------------------- */

typedef struct {
    cairo_t *cr;
    int width;
    int height;
} CyGameCanvas;

static CyGameCanvas cy_game_canvases[32];
static int cy_game_canvas_count = 0;
static GHashTable *cy_game_keys = NULL;
static double cy_game_mouse_x = 0.0;
static double cy_game_mouse_y = 0.0;
static bool cy_game_mouse_buttons[8] = {false, false, false, false, false, false, false, false};

static inline cy_int cy_game_register_canvas(cairo_t *cr, int width, int height)
{
    if (cy_game_canvas_count >= 32) {
        return 0;
    }

    cy_game_canvas_count++;
    CyGameCanvas *canvas = &cy_game_canvases[cy_game_canvas_count - 1];
    canvas->cr = cr;
    canvas->width = width;
    canvas->height = height;

    return (cy_int) cy_game_canvas_count;
}

static inline void cy_game_unregister_canvas(void)
{
    if (cy_game_canvas_count > 0) {
        cy_game_canvas_count--;
    }
}

static inline CyGameCanvas *cy_game_canvas(cy_int handle)
{
    if (handle <= 0 || handle > (cy_int) cy_game_canvas_count) {
        return NULL;
    }

    return &cy_game_canvases[handle - 1];
}

static inline void cy_game_set_key(guint keyval, bool pressed)
{
    const char *name = gdk_keyval_name(keyval);

    if (name == NULL) {
        return;
    }

    if (cy_game_keys == NULL) {
        cy_game_keys = g_hash_table_new_full(g_str_hash, g_str_equal, g_free, NULL);
    }

    g_hash_table_replace(
        cy_game_keys,
        g_strdup(name),
        GINT_TO_POINTER(pressed ? 1 : 0)
    );
}

static inline gboolean cy_game_key_pressed(
    GtkEventControllerKey *controller,
    guint keyval,
    guint keycode,
    GdkModifierType state,
    gpointer data
) {
    (void) controller;
    (void) keycode;
    (void) state;
    (void) data;

    cy_game_set_key(keyval, true);

    return FALSE;
}

static inline gboolean cy_game_key_released(
    GtkEventControllerKey *controller,
    guint keyval,
    guint keycode,
    GdkModifierType state,
    gpointer data
) {
    (void) controller;
    (void) keycode;
    (void) state;
    (void) data;

    cy_game_set_key(keyval, false);

    return FALSE;
}

static inline void cy_game_motion(
    GtkEventControllerMotion *controller,
    double x,
    double y,
    gpointer data
) {
    (void) controller;
    (void) data;

    cy_game_mouse_x = x;
    cy_game_mouse_y = y;
}

static inline void cy_game_click_pressed(
    GtkGestureClick *gesture,
    int n_press,
    double x,
    double y,
    gpointer data
) {
    (void) n_press;
    (void) data;

    cy_game_mouse_x = x;
    cy_game_mouse_y = y;

    guint button = gtk_gesture_single_get_current_button(GTK_GESTURE_SINGLE(gesture));

    if (button < 8) {
        cy_game_mouse_buttons[button] = true;
    }
}

static inline void cy_game_click_released(
    GtkGestureClick *gesture,
    int n_press,
    double x,
    double y,
    gpointer data
) {
    (void) n_press;
    (void) data;

    cy_game_mouse_x = x;
    cy_game_mouse_y = y;

    guint button = gtk_gesture_single_get_current_button(GTK_GESTURE_SINGLE(gesture));

    if (button < 8) {
        cy_game_mouse_buttons[button] = false;
    }
}

static inline cy_int cy_ui_game_area(cy_int width, cy_int height)
{
    GtkWidget *area = gtk_drawing_area_new();
    gtk_widget_set_size_request(area, (int) width, (int) height);
    gtk_widget_set_hexpand(area, TRUE);
    gtk_widget_set_vexpand(area, TRUE);
    gtk_widget_set_focusable(area, TRUE);

    GtkEventController *key = gtk_event_controller_key_new();
    g_signal_connect(key, "key-pressed", G_CALLBACK(cy_game_key_pressed), NULL);
    g_signal_connect(key, "key-released", G_CALLBACK(cy_game_key_released), NULL);
    gtk_widget_add_controller(area, key);

    GtkEventController *motion = gtk_event_controller_motion_new();
    g_signal_connect(motion, "motion", G_CALLBACK(cy_game_motion), NULL);
    gtk_widget_add_controller(area, motion);

    GtkGesture *click = gtk_gesture_click_new();
    gtk_gesture_single_set_button(GTK_GESTURE_SINGLE(click), 0);
    g_signal_connect(click, "pressed", G_CALLBACK(cy_game_click_pressed), NULL);
    g_signal_connect(click, "released", G_CALLBACK(cy_game_click_released), NULL);
    gtk_widget_add_controller(area, GTK_EVENT_CONTROLLER(click));

    return cy_ui_register(area);
}

static inline void cy_ui_game_focus(cy_int area)
{
    gtk_widget_grab_focus(cy_ui_widget(area));
}

static inline void cy_ui_game_queue_draw(cy_int area)
{
    gtk_widget_queue_draw(cy_ui_widget(area));
}

static inline void cy_game_clear(
    cy_int handle,
    cy_float red,
    cy_float green,
    cy_float blue,
    cy_float alpha
) {
    CyGameCanvas *canvas = cy_game_canvas(handle);

    if (canvas == NULL) {
        return;
    }

    cairo_set_source_rgba(canvas->cr, red, green, blue, alpha);
    cairo_paint(canvas->cr);
}

static inline void cy_game_rect(
    cy_int handle,
    cy_float x,
    cy_float y,
    cy_float width,
    cy_float height,
    cy_float red,
    cy_float green,
    cy_float blue,
    cy_float alpha,
    bool filled
) {
    CyGameCanvas *canvas = cy_game_canvas(handle);

    if (canvas == NULL) {
        return;
    }

    cairo_set_source_rgba(canvas->cr, red, green, blue, alpha);
    cairo_rectangle(canvas->cr, x, y, width, height);

    if (filled) {
        cairo_fill(canvas->cr);
    } else {
        cairo_stroke(canvas->cr);
    }
}

static inline void cy_game_circle(
    cy_int handle,
    cy_float x,
    cy_float y,
    cy_float radius,
    cy_float red,
    cy_float green,
    cy_float blue,
    cy_float alpha,
    bool filled
) {
    CyGameCanvas *canvas = cy_game_canvas(handle);

    if (canvas == NULL) {
        return;
    }

    cairo_set_source_rgba(canvas->cr, red, green, blue, alpha);
    cairo_arc(canvas->cr, x, y, radius, 0.0, 2.0 * G_PI);

    if (filled) {
        cairo_fill(canvas->cr);
    } else {
        cairo_stroke(canvas->cr);
    }
}

static inline void cy_game_line(
    cy_int handle,
    cy_float x1,
    cy_float y1,
    cy_float x2,
    cy_float y2,
    cy_float red,
    cy_float green,
    cy_float blue,
    cy_float alpha,
    cy_float width
) {
    CyGameCanvas *canvas = cy_game_canvas(handle);

    if (canvas == NULL) {
        return;
    }

    cairo_set_source_rgba(canvas->cr, red, green, blue, alpha);
    cairo_set_line_width(canvas->cr, width);
    cairo_move_to(canvas->cr, x1, y1);
    cairo_line_to(canvas->cr, x2, y2);
    cairo_stroke(canvas->cr);
}

static inline void cy_game_text(
    cy_int handle,
    const char *text,
    cy_float x,
    cy_float y,
    cy_float size,
    cy_float red,
    cy_float green,
    cy_float blue,
    cy_float alpha
) {
    CyGameCanvas *canvas = cy_game_canvas(handle);

    if (canvas == NULL) {
        return;
    }

    cairo_select_font_face(
        canvas->cr,
        "Sans",
        CAIRO_FONT_SLANT_NORMAL,
        CAIRO_FONT_WEIGHT_NORMAL
    );
    cairo_set_font_size(canvas->cr, size);
    cairo_set_source_rgba(canvas->cr, red, green, blue, alpha);
    cairo_move_to(canvas->cr, x, y);
    cairo_show_text(canvas->cr, text == NULL ? "" : text);
}

static inline cy_int cy_game_canvas_width(cy_int handle)
{
    CyGameCanvas *canvas = cy_game_canvas(handle);

    return canvas == NULL ? 0 : (cy_int) canvas->width;
}

static inline cy_int cy_game_canvas_height(cy_int handle)
{
    CyGameCanvas *canvas = cy_game_canvas(handle);

    return canvas == NULL ? 0 : (cy_int) canvas->height;
}

static inline void cy_game_push(cy_int handle)
{
    CyGameCanvas *canvas = cy_game_canvas(handle);

    if (canvas != NULL) {
        cairo_save(canvas->cr);
    }
}

static inline void cy_game_pop(cy_int handle)
{
    CyGameCanvas *canvas = cy_game_canvas(handle);

    if (canvas != NULL) {
        cairo_restore(canvas->cr);
    }
}

static inline void cy_game_translate(cy_int handle, cy_float x, cy_float y)
{
    CyGameCanvas *canvas = cy_game_canvas(handle);

    if (canvas != NULL) {
        cairo_translate(canvas->cr, x, y);
    }
}

static inline void cy_game_scale(cy_int handle, cy_float x, cy_float y)
{
    CyGameCanvas *canvas = cy_game_canvas(handle);

    if (canvas != NULL) {
        cairo_scale(canvas->cr, x, y);
    }
}

static inline void cy_game_rotate(cy_int handle, cy_float radians)
{
    CyGameCanvas *canvas = cy_game_canvas(handle);

    if (canvas != NULL) {
        cairo_rotate(canvas->cr, radians);
    }
}

static GHashTable *cy_game_images = NULL;

static inline GdkPixbuf *cy_game_pixbuf(const char *path)
{
    if (path == NULL || path[0] == '\0') {
        return NULL;
    }

    if (cy_game_images == NULL) {
        cy_game_images = g_hash_table_new_full(
            g_str_hash,
            g_str_equal,
            g_free,
            g_object_unref
        );
    }

    GdkPixbuf *pixbuf = g_hash_table_lookup(cy_game_images, path);

    if (pixbuf != NULL) {
        return pixbuf;
    }

    GError *error = NULL;
    pixbuf = gdk_pixbuf_new_from_file(path, &error);

    if (pixbuf == NULL) {
        if (error != NULL) {
            g_error_free(error);
        }

        return NULL;
    }

    g_hash_table_insert(cy_game_images, g_strdup(path), pixbuf);

    return pixbuf;
}

static inline bool cy_game_draw_image(
    cy_int handle,
    const char *path,
    cy_float x,
    cy_float y,
    cy_float width,
    cy_float height
) {
    CyGameCanvas *canvas = cy_game_canvas(handle);
    GdkPixbuf *pixbuf = cy_game_pixbuf(path);

    if (canvas == NULL || pixbuf == NULL) {
        return false;
    }

    int pixbufWidth = gdk_pixbuf_get_width(pixbuf);
    int pixbufHeight = gdk_pixbuf_get_height(pixbuf);

    if (pixbufWidth <= 0 || pixbufHeight <= 0) {
        return false;
    }

    cairo_save(canvas->cr);
    cairo_translate(canvas->cr, x, y);
    cairo_scale(
        canvas->cr,
        width / (cy_float) pixbufWidth,
        height / (cy_float) pixbufHeight
    );
    gdk_cairo_set_source_pixbuf(canvas->cr, pixbuf, 0.0, 0.0);
    cairo_paint(canvas->cr);
    cairo_restore(canvas->cr);

    return true;
}

static inline bool cy_game_draw_image_part_alpha(
    cy_int handle,
    const char *path,
    cy_float sourceX,
    cy_float sourceY,
    cy_float sourceWidth,
    cy_float sourceHeight,
    cy_float x,
    cy_float y,
    cy_float width,
    cy_float height,
    cy_float alpha
) {
    CyGameCanvas *canvas = cy_game_canvas(handle);
    GdkPixbuf *pixbuf = cy_game_pixbuf(path);

    if (canvas == NULL || pixbuf == NULL) {
        return false;
    }

    int pixbufWidth = gdk_pixbuf_get_width(pixbuf);
    int pixbufHeight = gdk_pixbuf_get_height(pixbuf);
    int left = (int) sourceX;
    int top = (int) sourceY;
    int partWidth = (int) sourceWidth;
    int partHeight = (int) sourceHeight;

    if (left < 0) {
        left = 0;
    }

    if (top < 0) {
        top = 0;
    }

    if (partWidth <= 0 || partHeight <= 0) {
        return false;
    }

    if (left + partWidth > pixbufWidth) {
        partWidth = pixbufWidth - left;
    }

    if (top + partHeight > pixbufHeight) {
        partHeight = pixbufHeight - top;
    }

    if (partWidth <= 0 || partHeight <= 0) {
        return false;
    }

    GdkPixbuf *sub = gdk_pixbuf_new_subpixbuf(
        pixbuf,
        left,
        top,
        partWidth,
        partHeight
    );

    if (sub == NULL) {
        return false;
    }

    cairo_save(canvas->cr);
    cairo_translate(canvas->cr, x, y);
    cairo_scale(
        canvas->cr,
        width / (cy_float) partWidth,
        height / (cy_float) partHeight
    );
    gdk_cairo_set_source_pixbuf(canvas->cr, sub, 0.0, 0.0);
    cairo_paint_with_alpha(
        canvas->cr,
        alpha < 0.0 ? 0.0 : (alpha > 1.0 ? 1.0 : alpha)
    );
    cairo_restore(canvas->cr);
    g_object_unref(sub);

    return true;
}

static inline bool cy_game_draw_image_part(
    cy_int handle,
    const char *path,
    cy_float sourceX,
    cy_float sourceY,
    cy_float sourceWidth,
    cy_float sourceHeight,
    cy_float x,
    cy_float y,
    cy_float width,
    cy_float height
) {
    return cy_game_draw_image_part_alpha(
        handle,
        path,
        sourceX,
        sourceY,
        sourceWidth,
        sourceHeight,
        x,
        y,
        width,
        height,
        1.0
    );
}

static inline cy_int cy_game_image_width(const char *path)
{
    GdkPixbuf *pixbuf = cy_game_pixbuf(path);

    return pixbuf == NULL ? 0 : (cy_int) gdk_pixbuf_get_width(pixbuf);
}

static inline cy_int cy_game_image_height(const char *path)
{
    GdkPixbuf *pixbuf = cy_game_pixbuf(path);

    return pixbuf == NULL ? 0 : (cy_int) gdk_pixbuf_get_height(pixbuf);
}

static inline bool cy_game_key_down(const char *key)
{
    if (cy_game_keys == NULL || key == NULL) {
        return false;
    }

    return g_hash_table_lookup(cy_game_keys, key) == GINT_TO_POINTER(1);
}

static inline cy_float cy_game_mouse_x_position(void)
{
    return (cy_float) cy_game_mouse_x;
}

static inline cy_float cy_game_mouse_y_position(void)
{
    return (cy_float) cy_game_mouse_y;
}

static inline bool cy_game_mouse_down(cy_int button)
{
    if (button < 0 || button >= 8) {
        return false;
    }

    return cy_game_mouse_buttons[button];
}

static inline void cy_game_draw(
    GtkDrawingArea *area,
    cairo_t *cr,
    int width,
    int height,
    gpointer data
) {
    (void) area;

    cy_int handle = cy_game_register_canvas(cr, width, height);

    if (handle != 0) {
        cy_ui_call_closure_int((CyClosure *) data, handle);
    }

    cy_game_unregister_canvas();
}

static inline void cy_ui_game_on_draw_closure(cy_int area, CyClosure *closure)
{
    cy_add_root(closure);

    gtk_drawing_area_set_draw_func(
        GTK_DRAWING_AREA(cy_ui_widget(area)),
        cy_game_draw,
        closure,
        NULL
    );
}

typedef struct {
    CyClosure *closure;
    gint64 last;
    cy_int area;
    guint source;
} CyGameTick;

static CyGameTick *cy_game_tick_state = NULL;

static inline gboolean cy_game_tick(gpointer data)
{
    CyGameTick *state = (CyGameTick *) data;
    gint64 now = g_get_monotonic_time();
    double delta = (double) (now - state->last) / 1000000.0;

    if (delta < 0.0) {
        delta = 0.0;
    }

    if (delta > 0.1) {
        delta = 0.1;
    }

    state->last = now;
    cy_ui_call_closure_float(state->closure, (cy_float) delta);
    gtk_widget_queue_draw(cy_ui_widget(state->area));

    return G_SOURCE_CONTINUE;
}

static inline void cy_ui_game_start_closure(cy_int area, CyClosure *closure)
{
    cy_add_root(closure);

    if (cy_game_tick_state != NULL) {
        g_source_remove(cy_game_tick_state->source);
        g_free(cy_game_tick_state);
    }

    CyGameTick *state = g_new0(CyGameTick, 1);
    state->closure = closure;
    state->last = g_get_monotonic_time();
    state->area = area;
    state->source = g_timeout_add(16, cy_game_tick, state);
    cy_game_tick_state = state;
}

static inline void cy_ui_game_stop(void)
{
    if (cy_game_tick_state != NULL) {
        g_source_remove(cy_game_tick_state->source);
        g_free(cy_game_tick_state);
        cy_game_tick_state = NULL;
    }
}

#endif
