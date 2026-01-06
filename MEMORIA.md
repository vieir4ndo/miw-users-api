# PHP. Desarrollo de una API REST.

## Datos del alumno
- **Nombre:** Matheus Vieira Santos
- **Curso:** MiW UPM 25-26
- **Asignatura:** PHP

---

### 1. Entidade implementada
- **Result**: Representa el resultado de una operación o proceso realizado por un usuario en la aplicación. Cada resultado está asociado a un usuario específico y contiene información relevante sobre el resultado obtenido.

### 2. Endpoints Implementados
Se implementaron operaciones las siguientes operaciones para Results:

- `GET api/v1/results` para obtener todos los resultados paginados del usuario autenticado que ejecuta la petición. Si el usuario es admin, obtiene todos los resultados de todos los usuarios.
- `POST api/v1/results` para crear un nuevo resultado asociado al usuario autenticado que ejecuta la petición. Si el usuario es admin, puede crear resultados para cualquier usuario.
- `OPTIONS api/v1/results` para obtener las opciones disponibles en el endpoint `/results`.
- `GET api/v1/results/{resultId}` para obtener un resultado específico por su ID, siempre que pertenezca al usuario autenticado. Si el usuario es admin puede obtener cualquier resultado.
- `PUT api/v1/results/{resultId}` para actualizar un resultado específico por su ID, siempre que pertenezca al usuario autenticado. Si el usuario es admin puede actualizar cualquier resultado.
- `DELETE api/v1/results/{resultId}` para eliminar un resultado específico por su ID, siempre que pertenezca al usuario autenticado. Si el usuario es admin puede eliminar cualquier resultado.
- `OPTIONS api/v1/results/{resultId}` para obtener las opciones disponibles en el endpoint `/results/{resultId}`.

OBS:
- Todos los endpoints de Results requieren autenticación mediante JWT.
- Todos los endpoints nuevos están documentados en Swagger UI.

### 3. Modificaciones o ampliaciones realizadas
- Se alteró el endpoint de busqueda de usuarios para que la respuesta sea paginada.
- Se adicionaron validaciones en los endpoints de creacion y actualizacion de usuarios para asegurar que el email sea valido y la contrasena respecte las politicas de seguridad:
    - Longitud minima de 8 caracteres.
    - Al menos una letra mayuscula.
    - Al menos una letra minuscula.
    - Al menos un numero.
    - Al menos un caracter especial.
- Se ha implementado pruebas para aumentar la cobertura de tests en la entidade User.

OBS:
- Todas las modificaciones y ampliaciones que intereferen en la API están documentadas en Swagger UI.

### 4. Pruebas
#### 4.1 Pruebas unitarias
- Se han implementado pruebas unitarias para todas las nuevas clases, metodos y funcionalidades añadidas.
- Se han modificado las pruebas unitarias existentes para adaptarlas a los cambios realizados en la API.
- Cobertura de tests (`/docs/Coverage_Report`)

#### 4.2 Pruebas funcionales
- Comprobación de los endpoints de la aplicacion usando Swagger
