<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Native;

/**
 * Module 3D natif : GtkGLArea + OpenGL 3.3 via libepoxy.
 *
 * Le module fournit un petit moteur immédiat : shaders fixes, cubes et lignes.
 * Les matrices sont calculées côté CPU ; chaque primitive est envoyée dans un
 * VBO dynamique. Aucune dépendance à un moteur 3D externe.
 */
final class GLModule implements NativeModule
{
    public function name(): string
    {
        return 'gl';
    }

    public function functions(): array
    {
        return [
            'gl_area' => new NativeFunction(
                'gl_area',
                ['width' => 'int', 'height' => 'int'],
                'int',
            ),
            'gl_on_draw_closure' => new NativeFunction(
                'gl_on_draw_closure',
                ['area' => 'int', 'callback' => 'callable'],
                'void',
            ),
            'gl_on_update_closure' => new NativeFunction(
                'gl_on_update_closure',
                ['area' => 'int', 'callback' => 'callable'],
                'void',
            ),
            'gl_start' => new NativeFunction('gl_start', ['area' => 'int'], 'void'),
            'gl_stop' => new NativeFunction('gl_stop', ['area' => 'int'], 'void'),
            'gl_focus' => new NativeFunction('gl_focus', ['area' => 'int'], 'void'),
            'gl_clear' => new NativeFunction(
                'gl_clear',
                [
                    'area' => 'int',
                    'r' => 'float',
                    'g' => 'float',
                    'b' => 'float',
                    'a' => 'float',
                ],
                'void',
            ),
            'gl_camera' => new NativeFunction(
                'gl_camera',
                [
                    'area' => 'int',
                    'eyeX' => 'float',
                    'eyeY' => 'float',
                    'eyeZ' => 'float',
                    'targetX' => 'float',
                    'targetY' => 'float',
                    'targetZ' => 'float',
                    'fov' => 'float',
                    'near' => 'float',
                    'far' => 'float',
                ],
                'void',
            ),
            'gl_blend' => new NativeFunction(
                'gl_blend',
                ['area' => 'int', 'enabled' => 'bool'],
                'void',
            ),
            'gl_light' => new NativeFunction(                'gl_light',
                [
                    'area' => 'int',
                    'x' => 'float',
                    'y' => 'float',
                    'z' => 'float',
                    'ambient' => 'float',
                ],
                'void',
            ),
            'gl_cube' => new NativeFunction(                'gl_cube',
                [
                    'area' => 'int',
                    'x' => 'float',
                    'y' => 'float',
                    'z' => 'float',
                    'size' => 'float',
                    'r' => 'float',
                    'g' => 'float',
                    'b' => 'float',
                    'a' => 'float',
                ],
                'void',
            ),
            'gl_cube_rotated' => new NativeFunction(
                'gl_cube_rotated',
                [
                    'area' => 'int',
                    'x' => 'float',
                    'y' => 'float',
                    'z' => 'float',
                    'size' => 'float',
                    'rx' => 'float',
                    'ry' => 'float',
                    'rz' => 'float',
                    'r' => 'float',
                    'g' => 'float',
                    'b' => 'float',
                    'a' => 'float',
                ],
                'void',
            ),
            'gl_texture_cube' => new NativeFunction(
                'gl_texture_cube',
                [
                    'area' => 'int',
                    'x' => 'float',
                    'y' => 'float',
                    'z' => 'float',
                    'size' => 'float',
                    'r' => 'float',
                    'g' => 'float',
                    'b' => 'float',
                    'a' => 'float',
                    'path' => 'string',
                ],
                'void',
            ),
            'gl_line' => new NativeFunction(                'gl_line',
                [
                    'area' => 'int',
                    'x1' => 'float',
                    'y1' => 'float',
                    'z1' => 'float',
                    'x2' => 'float',
                    'y2' => 'float',
                    'z2' => 'float',
                    'r' => 'float',
                    'g' => 'float',
                    'b' => 'float',
                    'a' => 'float',
                ],
                'void',
            ),
            'gl_grid' => new NativeFunction(
                'gl_grid',
                [
                    'area' => 'int',
                    'y' => 'float',
                    'extent' => 'float',
                    'step' => 'float',
                    'r' => 'float',
                    'g' => 'float',
                    'b' => 'float',
                    'a' => 'float',
                ],
                'void',
            ),
            'gl_error' => new NativeFunction('gl_error', ['area' => 'int'], 'string'),
            'gl_width' => new NativeFunction('gl_width', ['area' => 'int'], 'int'),
            'gl_height' => new NativeFunction('gl_height', ['area' => 'int'], 'int'),
        ];
    }

    public function includes(): array
    {
        return [
            '#include <epoxy/gl.h>',
        ];
    }

    public function source(): string
    {
        return <<<'C'
            typedef struct CyGlTexture {
                char *path;
                GLuint id;
                struct CyGlTexture *next;
            } CyGlTexture;

            typedef struct CyGlCanvas {
                cy_int handle;
                GtkWidget *area;
                bool initialized;
                bool failed;
                char error[256];
                int width;
                int height;
                CyClosure *draw_closure;
                CyClosure *update_closure;
                guint tick_source;
                gint64 last_tick;
                GLuint program;
                GLuint vao;
                GLuint vbo;
                GLint u_mvp;
                GLint u_color;
                GLint u_model;
                GLint u_light;
                GLint u_ambient;
                GLint u_lit;
                GLint u_texture;
                GLint u_textured;
                CyGlTexture *textures;
                float light[3];
                float ambient;
                float mvp[16];
                float eye[3];
                float target[3];
                float fov;
                float near_plane;
                float far_plane;
                struct CyGlCanvas *next;
            } CyGlCanvas;

            static CyGlCanvas *cy_gl_canvases = NULL;

            static const float cy_gl_cube_vertices[288] = {
                -0.5f, -0.5f, 0.5f, 0.0f, 0.0f, 1.0f, 0.0f, 1.0f,
                0.5f, -0.5f, 0.5f, 0.0f, 0.0f, 1.0f, 1.0f, 1.0f,
                0.5f, 0.5f, 0.5f, 0.0f, 0.0f, 1.0f, 1.0f, 0.0f,
                -0.5f, -0.5f, 0.5f, 0.0f, 0.0f, 1.0f, 0.0f, 1.0f,
                0.5f, 0.5f, 0.5f, 0.0f, 0.0f, 1.0f, 1.0f, 0.0f,
                -0.5f, 0.5f, 0.5f, 0.0f, 0.0f, 1.0f, 0.0f, 0.0f,
                0.5f, -0.5f, -0.5f, 0.0f, 0.0f, -1.0f, 0.0f, 1.0f,
                -0.5f, -0.5f, -0.5f, 0.0f, 0.0f, -1.0f, 1.0f, 1.0f,
                -0.5f, 0.5f, -0.5f, 0.0f, 0.0f, -1.0f, 1.0f, 0.0f,
                0.5f, -0.5f, -0.5f, 0.0f, 0.0f, -1.0f, 0.0f, 1.0f,
                -0.5f, 0.5f, -0.5f, 0.0f, 0.0f, -1.0f, 1.0f, 0.0f,
                0.5f, 0.5f, -0.5f, 0.0f, 0.0f, -1.0f, 0.0f, 0.0f,
                -0.5f, -0.5f, -0.5f, -1.0f, 0.0f, 0.0f, 0.0f, 1.0f,
                -0.5f, -0.5f, 0.5f, -1.0f, 0.0f, 0.0f, 1.0f, 1.0f,
                -0.5f, 0.5f, 0.5f, -1.0f, 0.0f, 0.0f, 1.0f, 0.0f,
                -0.5f, -0.5f, -0.5f, -1.0f, 0.0f, 0.0f, 0.0f, 1.0f,
                -0.5f, 0.5f, 0.5f, -1.0f, 0.0f, 0.0f, 1.0f, 0.0f,
                -0.5f, 0.5f, -0.5f, -1.0f, 0.0f, 0.0f, 0.0f, 0.0f,
                0.5f, -0.5f, 0.5f, 1.0f, 0.0f, 0.0f, 0.0f, 1.0f,
                0.5f, -0.5f, -0.5f, 1.0f, 0.0f, 0.0f, 1.0f, 1.0f,
                0.5f, 0.5f, -0.5f, 1.0f, 0.0f, 0.0f, 1.0f, 0.0f,
                0.5f, -0.5f, 0.5f, 1.0f, 0.0f, 0.0f, 0.0f, 1.0f,
                0.5f, 0.5f, -0.5f, 1.0f, 0.0f, 0.0f, 1.0f, 0.0f,
                0.5f, 0.5f, 0.5f, 1.0f, 0.0f, 0.0f, 0.0f, 0.0f,
                -0.5f, 0.5f, 0.5f, 0.0f, 1.0f, 0.0f, 0.0f, 1.0f,
                0.5f, 0.5f, 0.5f, 0.0f, 1.0f, 0.0f, 1.0f, 1.0f,
                0.5f, 0.5f, -0.5f, 0.0f, 1.0f, 0.0f, 1.0f, 0.0f,
                -0.5f, 0.5f, 0.5f, 0.0f, 1.0f, 0.0f, 0.0f, 1.0f,
                0.5f, 0.5f, -0.5f, 0.0f, 1.0f, 0.0f, 1.0f, 0.0f,
                -0.5f, 0.5f, -0.5f, 0.0f, 1.0f, 0.0f, 0.0f, 0.0f,
                -0.5f, -0.5f, -0.5f, 0.0f, -1.0f, 0.0f, 0.0f, 1.0f,
                0.5f, -0.5f, -0.5f, 0.0f, -1.0f, 0.0f, 1.0f, 1.0f,
                0.5f, -0.5f, 0.5f, 0.0f, -1.0f, 0.0f, 1.0f, 0.0f,
                -0.5f, -0.5f, -0.5f, 0.0f, -1.0f, 0.0f, 0.0f, 1.0f,
                0.5f, -0.5f, 0.5f, 0.0f, -1.0f, 0.0f, 1.0f, 0.0f,
                -0.5f, -0.5f, 0.5f, 0.0f, -1.0f, 0.0f, 0.0f, 0.0f,
            };


            static CyGlCanvas *cy_gl_find(cy_int handle)
            {
                CyGlCanvas *canvas = cy_gl_canvases;

                while (canvas != NULL) {
                    if (canvas->handle == handle) {
                        return canvas;
                    }

                    canvas = canvas->next;
                }

                return NULL;
            }

            static void cy_gl_mat_identity(float *m)
            {
                memset(m, 0, sizeof(float) * 16);
                m[0] = 1.0f;
                m[5] = 1.0f;
                m[10] = 1.0f;
                m[15] = 1.0f;
            }

            static void cy_gl_mat_mul(float *out, const float *a, const float *b)
            {
                float result[16];

                for (int column = 0; column < 4; column++) {
                    for (int row = 0; row < 4; row++) {
                        result[column * 4 + row] =
                            a[0 * 4 + row] * b[column * 4 + 0]
                            + a[1 * 4 + row] * b[column * 4 + 1]
                            + a[2 * 4 + row] * b[column * 4 + 2]
                            + a[3 * 4 + row] * b[column * 4 + 3];
                    }
                }

                memcpy(out, result, sizeof result);
            }

            static void cy_gl_mat_perspective(
                float *m,
                float fov_degrees,
                float aspect,
                float near_plane,
                float far_plane
            ) {
                float fov = fov_degrees * 3.14159265358979323846f / 180.0f;
                float f = 1.0f / tanf(fov / 2.0f);

                memset(m, 0, sizeof(float) * 16);
                m[0] = f / (aspect <= 0.0f ? 1.0f : aspect);
                m[5] = f;
                m[10] = (far_plane + near_plane) / (near_plane - far_plane);
                m[11] = -1.0f;
                m[14] = (2.0f * far_plane * near_plane) / (near_plane - far_plane);
            }

            static void cy_gl_vec_cross(
                const float *a,
                const float *b,
                float *out
            ) {
                out[0] = a[1] * b[2] - a[2] * b[1];
                out[1] = a[2] * b[0] - a[0] * b[2];
                out[2] = a[0] * b[1] - a[1] * b[0];
            }

            static float cy_gl_vec_normalize(float *v)
            {
                float length = sqrtf(v[0] * v[0] + v[1] * v[1] + v[2] * v[2]);

                if (length <= 0.000001f) {
                    return 0.0f;
                }

                v[0] /= length;
                v[1] /= length;
                v[2] /= length;

                return length;
            }

            static void cy_gl_mat_look_at(
                float *m,
                const float *eye,
                const float *target,
                const float *up
            ) {
                float forward[3] = {
                    target[0] - eye[0],
                    target[1] - eye[1],
                    target[2] - eye[2],
                };
                float side[3];
                float upn[3];

                if (cy_gl_vec_normalize(forward) == 0.0f) {
                    forward[2] = -1.0f;
                }

                cy_gl_vec_cross(forward, up, side);
                cy_gl_vec_normalize(side);
                cy_gl_vec_cross(side, forward, upn);

                memset(m, 0, sizeof(float) * 16);
                m[0] = side[0];
                m[4] = side[1];
                m[8] = side[2];
                m[12] = -(side[0] * eye[0] + side[1] * eye[1] + side[2] * eye[2]);
                m[1] = upn[0];
                m[5] = upn[1];
                m[9] = upn[2];
                m[13] = -(upn[0] * eye[0] + upn[1] * eye[1] + upn[2] * eye[2]);
                m[2] = -forward[0];
                m[6] = -forward[1];
                m[10] = -forward[2];
                m[14] = forward[0] * eye[0] + forward[1] * eye[1] + forward[2] * eye[2];
                m[15] = 1.0f;
            }

            static void cy_gl_mat_model(
                float *m,
                float x,
                float y,
                float z,
                float size,
                float rx,
                float ry,
                float rz
            ) {
                float translation[16];
                float scale[16];
                float rotate_x[16];
                float rotate_y[16];
                float rotate_z[16];
                float temporary[16];
                float cx = cosf(rx);
                float sx = sinf(rx);
                float cy = cosf(ry);
                float sy = sinf(ry);
                float cz = cosf(rz);
                float sz = sinf(rz);

                cy_gl_mat_identity(translation);
                translation[12] = x;
                translation[13] = y;
                translation[14] = z;

                cy_gl_mat_identity(scale);
                scale[0] = size;
                scale[5] = size;
                scale[10] = size;

                cy_gl_mat_identity(rotate_x);
                rotate_x[5] = cx;
                rotate_x[6] = sx;
                rotate_x[9] = -sx;
                rotate_x[10] = cx;

                cy_gl_mat_identity(rotate_y);
                rotate_y[0] = cy;
                rotate_y[2] = -sy;
                rotate_y[8] = sy;
                rotate_y[10] = cy;

                cy_gl_mat_identity(rotate_z);
                rotate_z[0] = cz;
                rotate_z[1] = sz;
                rotate_z[4] = -sz;
                rotate_z[5] = cz;

                cy_gl_mat_mul(temporary, translation, rotate_z);
                cy_gl_mat_mul(temporary, temporary, rotate_y);
                cy_gl_mat_mul(temporary, temporary, rotate_x);
                cy_gl_mat_mul(m, temporary, scale);
            }

            static GLuint cy_gl_compile_shader(GLenum type, const char *source)
            {
                GLuint shader = glCreateShader(type);
                glShaderSource(shader, 1, &source, NULL);
                glCompileShader(shader);

                GLint status = GL_FALSE;
                glGetShaderiv(shader, GL_COMPILE_STATUS, &status);

                if (status != GL_TRUE) {
                    char log[512];
                    glGetShaderInfoLog(shader, 512, NULL, log);
                    g_printerr("cyonima: shader OpenGL : %s\n", log);
                    glDeleteShader(shader);
                    return 0;
                }

                return shader;
            }

            static bool cy_gl_init(CyGlCanvas *canvas)
            {
                if (canvas->initialized) {
                    return !canvas->failed;
                }

                canvas->initialized = true;

                static const char *vertex_source =
                    "#version 330 core\n"
                    "layout(location = 0) in vec3 a_position;\n"
                    "layout(location = 1) in vec3 a_normal;\n"
                    "layout(location = 2) in vec2 a_uv;\n"
                    "uniform mat4 u_mvp;\n"
                    "uniform mat4 u_model;\n"
                    "out vec3 v_normal;\n"
                    "out vec2 v_uv;\n"
                    "void main() {\n"
                    "    gl_Position = u_mvp * vec4(a_position, 1.0);\n"
                    "    v_normal = mat3(u_model) * a_normal;\n"
                    "    v_uv = a_uv;\n"
                    "}\n";

                static const char *fragment_source =
                    "#version 330 core\n"
                    "uniform vec4 u_color;\n"
                    "uniform vec3 u_light;\n"
                    "uniform float u_ambient;\n"
                    "uniform float u_lit;\n"
                    "uniform float u_textured;\n"
                    "uniform sampler2D u_texture;\n"
                    "in vec3 v_normal;\n"
                    "in vec2 v_uv;\n"
                    "out vec4 frag_color;\n"
                    "void main() {\n"
                    "    vec4 base = u_color;\n"
                    "    if (u_textured > 0.5) {\n"
                    "        base = base * texture(u_texture, v_uv);\n"
                    "    }\n"
                    "    if (u_lit < 0.5) {\n"
                    "        frag_color = base;\n"
                    "        return;\n"
                    "    }\n"
                    "    vec3 normal = normalize(v_normal);\n"
                    "    float diffuse = max(dot(normal, normalize(-u_light)), 0.0);\n"
                    "    float factor = u_ambient + (1.0 - u_ambient) * diffuse;\n"
                    "    frag_color = vec4(base.rgb * factor, base.a);\n"
                    "}\n";

                GLuint vertex = cy_gl_compile_shader(GL_VERTEX_SHADER, vertex_source);
                GLuint fragment = cy_gl_compile_shader(GL_FRAGMENT_SHADER, fragment_source);

                if (vertex == 0 || fragment == 0) {
                    canvas->failed = true;
                    snprintf(canvas->error, sizeof canvas->error, "compilation des shaders impossible");
                    return false;
                }

                GLuint program = glCreateProgram();
                glAttachShader(program, vertex);
                glAttachShader(program, fragment);
                glLinkProgram(program);

                GLint status = GL_FALSE;
                glGetProgramiv(program, GL_LINK_STATUS, &status);

                glDeleteShader(vertex);
                glDeleteShader(fragment);

                if (status != GL_TRUE) {
                    char log[512];
                    glGetProgramInfoLog(program, 512, NULL, log);
                    snprintf(canvas->error, sizeof canvas->error, "liaison du programme : %s", log);
                    glDeleteProgram(program);
                    canvas->failed = true;
                    return false;
                }

                canvas->program = program;
                canvas->u_mvp = glGetUniformLocation(program, "u_mvp");
                canvas->u_color = glGetUniformLocation(program, "u_color");
                canvas->u_model = glGetUniformLocation(program, "u_model");
                canvas->u_light = glGetUniformLocation(program, "u_light");
                canvas->u_ambient = glGetUniformLocation(program, "u_ambient");
                canvas->u_lit = glGetUniformLocation(program, "u_lit");
                canvas->u_texture = glGetUniformLocation(program, "u_texture");
                canvas->u_textured = glGetUniformLocation(program, "u_textured");
                canvas->textures = NULL;
                canvas->light[0] = 0.35f;
                canvas->light[1] = -0.8f;
                canvas->light[2] = -0.5f;
                canvas->ambient = 0.35f;

                glGenVertexArrays(1, &canvas->vao);
                glGenBuffers(1, &canvas->vbo);
                glBindVertexArray(canvas->vao);
                glBindBuffer(GL_ARRAY_BUFFER, canvas->vbo);
                glEnableVertexAttribArray(0);
                glVertexAttribPointer(0, 3, GL_FLOAT, GL_FALSE, 8 * sizeof(float), (void *) 0);
                glEnableVertexAttribArray(1);
                glVertexAttribPointer(1, 3, GL_FLOAT, GL_FALSE, 8 * sizeof(float), (void *) (3 * sizeof(float)));
                glEnableVertexAttribArray(2);
                glVertexAttribPointer(2, 2, GL_FLOAT, GL_FALSE, 8 * sizeof(float), (void *) (6 * sizeof(float)));

                glEnable(GL_DEPTH_TEST);
                glDepthFunc(GL_LEQUAL);
                glClearColor(0.04f, 0.05f, 0.08f, 1.0f);

                return true;
            }

            static GLuint cy_gl_texture(CyGlCanvas *canvas, const char *path)
            {
                if (path == NULL || path[0] == '\0') {
                    return 0;
                }

                CyGlTexture *cursor = canvas->textures;

                while (cursor != NULL) {
                    if (strcmp(cursor->path, path) == 0) {
                        return cursor->id;
                    }

                    cursor = cursor->next;
                }

                GError *error = NULL;
                GdkPixbuf *pixbuf = gdk_pixbuf_new_from_file(path, &error);

                if (pixbuf == NULL) {
                    if (error != NULL) {
                        g_error_free(error);
                    }

                    return 0;
                }

                GdkPixbuf *rgba = gdk_pixbuf_add_alpha(pixbuf, FALSE, 0, 0, 0);
                g_object_unref(pixbuf);

                if (rgba == NULL) {
                    return 0;
                }

                int width = gdk_pixbuf_get_width(rgba);
                int height = gdk_pixbuf_get_height(rgba);
                const guchar *pixels = gdk_pixbuf_get_pixels(rgba);
                GLuint id = 0;
                glGenTextures(1, &id);
                glBindTexture(GL_TEXTURE_2D, id);
                glTexParameteri(GL_TEXTURE_2D, GL_TEXTURE_MIN_FILTER, GL_LINEAR);
                glTexParameteri(GL_TEXTURE_2D, GL_TEXTURE_MAG_FILTER, GL_LINEAR);
                glTexParameteri(GL_TEXTURE_2D, GL_TEXTURE_WRAP_S, GL_REPEAT);
                glTexParameteri(GL_TEXTURE_2D, GL_TEXTURE_WRAP_T, GL_REPEAT);
                glPixelStorei(GL_UNPACK_ALIGNMENT, 1);
                glTexImage2D(
                    GL_TEXTURE_2D,
                    0,
                    GL_RGBA,
                    width,
                    height,
                    0,
                    GL_RGBA,
                    GL_UNSIGNED_BYTE,
                    pixels
                );
                g_object_unref(rgba);
                CyGlTexture *entry = g_new0(CyGlTexture, 1);
                entry->path = g_strdup(path);
                entry->id = id;
                entry->next = canvas->textures;
                canvas->textures = entry;

                return id;
            }

            static void cy_gl_draw(
                CyGlCanvas *canvas,
                const float *vertices,
                int count,
                GLenum mode,
                float r,
                float g,
                float b,
                float a,
                const float *model,
                GLuint texture
            ) {
                if (!cy_gl_init(canvas)) {
                    return;
                }

                float identity[16];
                cy_gl_mat_identity(identity);
                glUseProgram(canvas->program);
                glUniformMatrix4fv(canvas->u_mvp, 1, GL_FALSE, canvas->mvp);
                glUniformMatrix4fv(
                    canvas->u_model,
                    1,
                    GL_FALSE,
                    model != NULL ? model : identity
                );
                glUniform4f(canvas->u_color, r, g, b, a);
                glUniform3f(
                    canvas->u_light,
                    canvas->light[0],
                    canvas->light[1],
                    canvas->light[2]
                );
                glUniform1f(canvas->u_ambient, canvas->ambient);
                glUniform1f(canvas->u_lit, model != NULL ? 1.0f : 0.0f);
                glUniform1f(canvas->u_textured, texture != 0 ? 1.0f : 0.0f);
                glActiveTexture(GL_TEXTURE0);
                glBindTexture(GL_TEXTURE_2D, texture);
                glUniform1i(canvas->u_texture, 0);
                glBindVertexArray(canvas->vao);
                glBindBuffer(GL_ARRAY_BUFFER, canvas->vbo);
                glBufferData(
                    GL_ARRAY_BUFFER,
                    (GLsizeiptr) (count * 8 * (int) sizeof(float)),
                    vertices,
                    GL_STREAM_DRAW
                );
                glDrawArrays(mode, 0, count);
            }

            static void cy_gl_begin(CyGlCanvas *canvas)
            {
                int width = gtk_widget_get_width(canvas->area);
                int height = gtk_widget_get_height(canvas->area);

                if (width <= 0) {
                    width = canvas->width;
                }

                if (height <= 0) {
                    height = canvas->height;
                }

                canvas->width = width;
                canvas->height = height;
                glViewport(0, 0, width, height);
                glClear(GL_COLOR_BUFFER_BIT | GL_DEPTH_BUFFER_BIT);
            }

            static gboolean cy_gl_render(GtkGLArea *area, GdkGLContext *context, gpointer data)
            {
                (void) context;
                CyGlCanvas *canvas = (CyGlCanvas *) data;

                gtk_gl_area_make_current(area);

                if (gtk_gl_area_get_error(area) != NULL) {
                    return FALSE;
                }

                if (!cy_gl_init(canvas)) {
                    return FALSE;
                }

                cy_gl_begin(canvas);

                if (canvas->draw_closure != NULL) {
                    cy_ui_call_closure_int(canvas->draw_closure, canvas->handle);
                }

                return TRUE;
            }

            static void cy_gl_realize(GtkGLArea *area, gpointer data)
            {
                (void) data;

                gtk_gl_area_make_current(area);

                if (gtk_gl_area_get_error(area) != NULL) {
                    GError *error = gtk_gl_area_get_error(area);
                    g_printerr("cyonima: OpenGL indisponible : %s\n", error->message);
                }
            }

            static void cy_gl_destroy(GtkWidget *widget, gpointer data)
            {
                (void) widget;
                CyGlCanvas *canvas = (CyGlCanvas *) data;

                if (canvas->tick_source != 0) {
                    g_source_remove(canvas->tick_source);
                    canvas->tick_source = 0;
                }

                canvas->area = NULL;
            }

            static gboolean cy_gl_tick(gpointer data)
            {
                CyGlCanvas *canvas = (CyGlCanvas *) data;

                if (canvas->area == NULL) {
                    return G_SOURCE_REMOVE;
                }

                gint64 now = g_get_monotonic_time();
                float delta = (float) ((double) (now - canvas->last_tick) / 1000000.0);
                canvas->last_tick = now;

                if (delta < 0.0f) {
                    delta = 0.0f;
                }

                if (delta > 0.1f) {
                    delta = 0.1f;
                }

                if (canvas->update_closure != NULL) {
                    cy_ui_call_closure_float(canvas->update_closure, (cy_float) delta);
                }

                gtk_gl_area_queue_render(GTK_GL_AREA(canvas->area));

                return G_SOURCE_CONTINUE;
            }

            static cy_int fn_gl_area(cy_int width, cy_int height)
            {
                GtkWidget *area = gtk_gl_area_new();

                gtk_gl_area_set_required_version(GTK_GL_AREA(area), 3, 3);
                gtk_gl_area_set_has_depth_buffer(GTK_GL_AREA(area), TRUE);
                gtk_widget_set_size_request(area, width, height);
                gtk_widget_set_hexpand(area, TRUE);
                gtk_widget_set_vexpand(area, TRUE);

                cy_int handle = (cy_int) cy_ui_register(area);
                CyGlCanvas *canvas = g_new0(CyGlCanvas, 1);
                canvas->handle = handle;
                canvas->area = area;
                canvas->width = width;
                canvas->height = height;
                canvas->fov = 55.0f;
                canvas->near_plane = 0.1f;
                canvas->far_plane = 200.0f;
                canvas->eye[0] = 7.0f;
                canvas->eye[1] = 5.5f;
                canvas->eye[2] = 10.0f;
                canvas->target[0] = 0.0f;
                canvas->target[1] = 1.0f;
                canvas->target[2] = 0.0f;
                canvas->next = cy_gl_canvases;
                cy_gl_canvases = canvas;

                g_signal_connect(area, "realize", G_CALLBACK(cy_gl_realize), canvas);
                g_signal_connect(area, "render", G_CALLBACK(cy_gl_render), canvas);
                g_signal_connect(area, "destroy", G_CALLBACK(cy_gl_destroy), canvas);

                return handle;
            }

            static void fn_gl_on_draw_closure(cy_int area, CyClosure *closure)
            {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return;
                }

                cy_add_root(closure);
                canvas->draw_closure = closure;
            }

            static void fn_gl_on_update_closure(cy_int area, CyClosure *closure)
            {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return;
                }

                cy_add_root(closure);
                canvas->update_closure = closure;
            }

            static void fn_gl_start(cy_int area)
            {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL || canvas->area == NULL) {
                    return;
                }

                if (canvas->tick_source != 0) {
                    g_source_remove(canvas->tick_source);
                }

                canvas->last_tick = g_get_monotonic_time();
                canvas->tick_source = g_timeout_add(16, cy_gl_tick, canvas);
                gtk_gl_area_queue_render(GTK_GL_AREA(canvas->area));
            }

            static void fn_gl_stop(cy_int area)
            {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas != NULL && canvas->tick_source != 0) {
                    g_source_remove(canvas->tick_source);
                    canvas->tick_source = 0;
                }
            }

            static void fn_gl_focus(cy_int area)
            {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas != NULL && canvas->area != NULL) {
                    gtk_widget_grab_focus(canvas->area);
                }
            }

            static void fn_gl_clear(cy_int area, cy_float r, cy_float g, cy_float b, cy_float a)
            {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return;
                }

                glClearColor((float) r, (float) g, (float) b, (float) a);
                glClear(GL_COLOR_BUFFER_BIT | GL_DEPTH_BUFFER_BIT);
            }

            static void fn_gl_camera(
                cy_int area,
                cy_float eyeX,
                cy_float eyeY,
                cy_float eyeZ,
                cy_float targetX,
                cy_float targetY,
                cy_float targetZ,
                cy_float fov,
                cy_float near_plane,
                cy_float far_plane
            ) {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return;
                }

                canvas->eye[0] = (float) eyeX;
                canvas->eye[1] = (float) eyeY;
                canvas->eye[2] = (float) eyeZ;
                canvas->target[0] = (float) targetX;
                canvas->target[1] = (float) targetY;
                canvas->target[2] = (float) targetZ;
                canvas->fov = (float) fov;
                canvas->near_plane = (float) near_plane;
                canvas->far_plane = (float) far_plane;
            }

            static void cy_gl_update_matrices(CyGlCanvas *canvas)
            {
                float projection[16];
                float view[16];
                float up[3] = {0.0f, 1.0f, 0.0f};
                float aspect = canvas->height > 0
                    ? (float) canvas->width / (float) canvas->height
                    : 1.0f;

                cy_gl_mat_perspective(
                    projection,
                    canvas->fov,
                    aspect,
                    canvas->near_plane,
                    canvas->far_plane
                );
                cy_gl_mat_look_at(view, canvas->eye, canvas->target, up);
                cy_gl_mat_mul(canvas->mvp, projection, view);
            }

            static void fn_gl_blend(cy_int area, cy_bool enabled)
            {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return;
                }

                if (enabled) {
                    glEnable(GL_BLEND);
                    glBlendFunc(GL_SRC_ALPHA, GL_ONE_MINUS_SRC_ALPHA);
                    glDepthMask(GL_FALSE);
                } else {
                    glDisable(GL_BLEND);
                    glDepthMask(GL_TRUE);
                }
            }

            static void fn_gl_light(
                cy_int area,
                cy_float x,
                cy_float y,
                cy_float z,
                cy_float ambient
            ) {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return;
                }

                canvas->light[0] = (float) x;
                canvas->light[1] = (float) y;
                canvas->light[2] = (float) z;
                float value = (float) ambient;

                if (value < 0.0f) {
                    value = 0.0f;
                }

                if (value > 1.0f) {
                    value = 1.0f;
                }

                canvas->ambient = value;
            }

            static void fn_gl_cube(
                cy_int area,
                cy_float x,
                cy_float y,
                cy_float z,
                cy_float size,
                cy_float r,
                cy_float g,
                cy_float b,
                cy_float a
            ) {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return;
                }

                float base[16];
                float model[16];

                cy_gl_update_matrices(canvas);
                cy_gl_mat_model(base, x, y, z, size, 0.0f, 0.0f, 0.0f);
                cy_gl_mat_mul(model, canvas->mvp, base);
                memcpy(canvas->mvp, model, sizeof model);
                cy_gl_draw(canvas, cy_gl_cube_vertices, 36, GL_TRIANGLES, r, g, b, a, base, 0);
            }

            static void fn_gl_cube_rotated(
                cy_int area,
                cy_float x,
                cy_float y,
                cy_float z,
                cy_float size,
                cy_float rx,
                cy_float ry,
                cy_float rz,
                cy_float r,
                cy_float g,
                cy_float b,
                cy_float a
            ) {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return;
                }

                float base[16];
                float model[16];

                cy_gl_update_matrices(canvas);
                cy_gl_mat_model(base, x, y, z, size, rx, ry, rz);
                cy_gl_mat_mul(model, canvas->mvp, base);
                memcpy(canvas->mvp, model, sizeof model);
                cy_gl_draw(canvas, cy_gl_cube_vertices, 36, GL_TRIANGLES, r, g, b, a, base, 0);
            }

            static void fn_gl_texture_cube(
                cy_int area,
                cy_float x,
                cy_float y,
                cy_float z,
                cy_float size,
                cy_float r,
                cy_float g,
                cy_float b,
                cy_float a,
                const char *path
            ) {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return;
                }

                GLuint texture = cy_gl_texture(canvas, path);

                if (texture == 0) {
                    return;
                }

                float base[16];
                float model[16];

                cy_gl_update_matrices(canvas);
                cy_gl_mat_model(base, x, y, z, size, 0.0f, 0.0f, 0.0f);
                cy_gl_mat_mul(model, canvas->mvp, base);
                memcpy(canvas->mvp, model, sizeof model);
                cy_gl_draw(
                    canvas,
                    cy_gl_cube_vertices,
                    36,
                    GL_TRIANGLES,
                    r,
                    g,
                    b,
                    a,
                    base,
                    texture
                );
            }

            static void fn_gl_line(
                cy_int area,
                cy_float x1,
                cy_float y1,
                cy_float z1,
                cy_float x2,
                cy_float y2,
                cy_float z2,
                cy_float r,
                cy_float g,
                cy_float b,
                cy_float a
            ) {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return;
                }

                float vertices[16] = {
                    (float) x1, (float) y1, (float) z1, 0.0f, 0.0f, 1.0f, 0.0f, 0.0f,
                    (float) x2, (float) y2, (float) z2, 0.0f, 0.0f, 1.0f, 0.0f, 0.0f,
                };

                cy_gl_update_matrices(canvas);
                cy_gl_draw(canvas, vertices, 2, GL_LINES, r, g, b, a, NULL, 0);
            }

            static void fn_gl_grid(
                cy_int area,
                cy_float y,
                cy_float extent,
                cy_float step,
                cy_float r,
                cy_float g,
                cy_float b,
                cy_float a
            ) {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL || step <= 0.0f || extent <= 0.0f) {
                    return;
                }

                int count = (int) (extent / step);

                if (count <= 0) {
                    return;
                }

                if (count > 200) {
                    count = 200;
                }

                int vertex_count = (count * 2 + 1) * 4;
                float *vertices = g_new(float, vertex_count * 8);
                int index = 0;

                for (int i = -count; i <= count; i++) {
                    float offset = (float) i * step;

                    vertices[index++] = offset;
                    vertices[index++] = (float) y;
                    vertices[index++] = -extent;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 1.0f;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 0.0f;
                    vertices[index++] = offset;
                    vertices[index++] = (float) y;
                    vertices[index++] = extent;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 1.0f;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 0.0f;

                    vertices[index++] = -extent;
                    vertices[index++] = (float) y;
                    vertices[index++] = offset;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 1.0f;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 0.0f;
                    vertices[index++] = extent;
                    vertices[index++] = (float) y;
                    vertices[index++] = offset;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 1.0f;
                    vertices[index++] = 0.0f;
                    vertices[index++] = 0.0f;
                }

                cy_gl_update_matrices(canvas);
                cy_gl_draw(canvas, vertices, vertex_count, GL_LINES, r, g, b, a, NULL, 0);
                g_free(vertices);
            }

            static const char *fn_gl_error(cy_int area)
            {
                CyGlCanvas *canvas = cy_gl_find(area);

                if (canvas == NULL) {
                    return cy_strdup("canvas OpenGL introuvable");
                }

                return cy_strdup(canvas->error);
            }

            static cy_int fn_gl_width(cy_int area)
            {
                CyGlCanvas *canvas = cy_gl_find(area);

                return canvas == NULL || canvas->area == NULL
                    ? 0
                    : (cy_int) gtk_widget_get_width(canvas->area);
            }

            static cy_int fn_gl_height(cy_int area)
            {
                CyGlCanvas *canvas = cy_gl_find(area);

                return canvas == NULL || canvas->area == NULL
                    ? 0
                    : (cy_int) gtk_widget_get_height(canvas->area);
            }
            C;
    }

    public function pkgConfig(): ?string
    {
        return 'epoxy';
    }

    public function linkFlags(): string
    {
        return '-lepoxy';
    }

    public function flatpakLibraries(): array
    {
        return [];
    }
}
