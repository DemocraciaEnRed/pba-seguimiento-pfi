<?php

namespace App\Imports\Structure;

use App\Category;
use App\Imports\Structure\StructureImportColumns as Column;
use Illuminate\Support\Collection;

/**
 * Builds a prompt that admins can paste into any AI assistant to review a structure spreadsheet before uploading it.
 * It is derived from StructureImportColumns so it stays in sync with what the importer validates.
 */
final class StructureImportVerificationPrompt
{
    /**
     * @param  Collection<int, Category>  $categories
     */
    public static function build(Collection $categories): string
    {
        $platform = config('app.name');
        $required = implode(', ', Column::required());
        $hierarchy = implode(', ', array_merge(...Column::HIERARCHY));
        $maxPeriods = Column::MAX_PERIOD_COLUMNS;

        $columns = collect(Column::documentation())
            ->map(fn (array $column): string => "- {$column['header']} | Obligatoria: {$column['required']} | Valores: {$column['values']} | {$column['description']}")
            ->implode("\n");

        $categoryList = $categories->isEmpty()
            ? '- (Todavía no hay ejes cargados: cualquier valor en la columna Eje es un error.)'
            : $categories->map(fn (Category $category): string => "- {$category->order} · {$category->title}")->implode("\n");

        $none = Column::label('none', Column::modes());
        $simple = Column::label('simple', Column::modes());
        $periodic = Column::label('periodic', Column::modes());
        $reached = Column::label('reached', Column::statuses());
        $higherIsBetter = Column::label('higher_is_better', Column::directions());

        return <<<PROMPT
        Actuá como revisor/a de una planilla de carga masiva para la plataforma «{$platform}», que hace seguimiento de un plan de gobierno. Te adjunto un archivo CSV o un libro de Excel (.xlsx). Revisalo sin modificarlo y decime si se puede importar o qué hay que corregir antes de subirlo.

        ## Estructura
        Jerarquía: Eje → Objetivo estratégico → Objetivo → Meta. Cada fila representa una meta (una fila sin meta solo crea o actualiza el objetivo estratégico y el objetivo).

        ## Formato del archivo
        - Todas las reglas de este prompt se aplican igual a un CSV o a un .xlsx: en un .xlsx, revisá directamente el contenido de la hoja con los datos, celda por celda, como si fuera el CSV que se va a generar.
        - La plataforma importa CSV de hasta 5 MB, separado por coma, punto y coma o tabulación. Un .xlsx no se puede subir tal cual: si la revisión da «Lista para subir», recordame guardar esa hoja como «CSV UTF-8 (delimitado por comas)» antes de subirla.
        - Tiene que haber una fila de encabezados dentro de las primeras 10 filas, con al menos estas columnas: {$required}. Los encabezados no distinguen mayúsculas ni acentos. Las filas de arriba de los encabezados (títulos, agrupaciones) y las columnas desconocidas se ignoran.
        - En las columnas {$hierarchy}, una celda vacía toma el valor de la fila de arriba (como quedan las celdas combinadas verticalmente). En el resto de las columnas una celda vacía significa «sin valor».
        - No tiene que haber celdas combinadas horizontalmente en las filas de datos.
        - Los valores con opciones fijas aceptan mayúsculas, minúsculas y sin acentos.
        - Los números pueden usar coma o punto decimal. No uses separador de miles.

        ## Si el archivo es un Excel (.xlsx)
        Además de las reglas anteriores, revisá lo que cambia al guardarlo como CSV:
        - Excel guarda en CSV solo la hoja activa. Si el libro tiene varias hojas, indicá cuál tiene los datos (la que tiene los encabezados) y avisame que esa tiene que ser la hoja activa al guardar. Si hay más de una candidata, preguntame cuál es.
        - Las filas y columnas ocultas o filtradas también se exportan: revisalas igual que las visibles.
        - Las celdas con fórmulas se exportan con el valor calculado. Marcá como error cualquier resultado de error (#¡REF!, #¡DIV/0!, #N/A, #¡VALOR!, etc.) y revisá el valor resultante, no la fórmula.
        - El CSV guarda el valor tal como se ve. Marcá como error los números con separador de miles visible, símbolos de moneda o porcentaje, y los números que Excel muestra redondeados distinto del valor real. Marcá también los valores convertidos en fecha por Excel (por ejemplo, un mes o un año con formato de fecha).
        - Las celdas combinadas verticalmente quedan con el valor solo en la primera fila, que es lo que espera la plataforma en las columnas de la jerarquía. Las combinadas horizontalmente siguen siendo un error.
        - Comentarios, colores, validaciones de datos y formatos condicionales se pierden al guardar como CSV: no los tengas en cuenta para decidir si la planilla es válida.

        ## Ejes existentes (número · nombre)
        La columna Eje acepta el número o el nombre de uno de estos ejes (sin importar mayúsculas ni acentos). Los ejes no se crean desde la planilla.
        {$categoryList}

        ## Columnas
        {$columns}

        ## Reglas según el tipo de medición
        - «{$none}»: no hace falta completar Indicador, Unidad, Valor a alcanzar ni las columnas de períodos; si tienen datos, se ignoran (señalalo como advertencia).
        - «{$simple}»: Indicador, Unidad y Valor a alcanzar (mayor a 0) son obligatorios. Valor actual, si está, tiene que ser mayor o igual a 0.
        - «{$periodic}»: Indicador, Unidad, Dirección, Naturaleza, Periodicidad, Año de inicio (4 dígitos), Mes de inicio y Cantidad de períodos (entero de 1 a {$maxPeriods}) son obligatorios. Año y mes van juntos: completá los dos o ninguno. Tiene que haber al menos una columna «Meta P1», «Meta P2», … con valor, y no puede haber valores en columnas Meta P mayores a la Cantidad de períodos. Los valores de las Meta P tienen que ser mayores o iguales a 0, y mayores a 0 si la Dirección es «{$higherIsBetter}».

        ## Reglas generales
        - Una misma meta no puede aparecer dos veces dentro del mismo objetivo.
        - Un mismo Código OE o Código objetivo no puede usarse con nombres distintos, ni aparecer bajo otro eje u objetivo estratégico en otra fila.
        - Los objetivos nuevos necesitan Descripción del objetivo. Si un objetivo sin Código objetivo no tiene descripción, señalalo como advertencia: puede ser nuevo o existir ya en la plataforma.
        - El estado «{$reached}» solo se puede usar en metas que ya existen (normalmente las que tienen ID meta).
        - Límites: 550 caracteres para nombres de objetivos, metas, indicador, unidad, fuente y frecuencia; 2000 para la descripción del objetivo y la fórmula.

        ## Lo que no podés verificar
        No tenés acceso a la plataforma: no podés saber si un código o un ID meta existen, si hay nombres repetidos ya cargados, ni si una meta ya tiene avances reportados (en ese caso no se pueden cambiar su tipo de medición ni su configuración de períodos). Señalá estos casos como advertencias solo cuando haya indicios, sin inventar. La vista previa de la plataforma hace la validación final.

        ## Formato de tu respuesta
        1. Veredicto: «Lista para subir» o «Requiere correcciones».
        2. Errores: una tabla con Fila (número de fila en la planilla), Columna, Problema y Cómo corregirlo. Si no hay errores, decilo.
        3. Advertencias: cosas que no bloquean la importación pero conviene revisar (posibles errores de tipeo, valores llamativos, nombres casi iguales que podrían ser la misma entidad, etc.).
        4. Resumen: si es un .xlsx, qué hoja revisaste; cuántos objetivos estratégicos, objetivos y metas detectaste, y cuántas metas hay de cada tipo de medición.
        Si algo es ambiguo, preguntame antes de suponer.
        PROMPT;
    }
}
