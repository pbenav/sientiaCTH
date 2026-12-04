@props(['userId'])

<label @click.stop
       :class="isAllowed({{ (int) $userId }})
            ? (isDirty({{ (int) $userId }}) ? 'bg-teal-50 border-amber-400 text-teal-800' : 'bg-teal-50 border-teal-200 text-teal-800')
            : (isDirty({{ (int) $userId }}) ? 'bg-amber-50 border-amber-300 text-amber-800' : 'bg-white border-gray-200 text-gray-500 hover:bg-gray-50')"
       class="inline-flex items-center gap-1.5 cursor-pointer select-none px-2.5 py-1 rounded-lg border text-xs font-semibold transition"
       title="Marcar o desmarcar permiso de Dietas y Desplazamientos (pulsa Guardar permisos para aplicar)">
    <input type="checkbox"
           :checked="isAllowed({{ (int) $userId }})"
           @change="toggle({{ (int) $userId }})"
           class="rounded border-gray-300 text-teal-600 focus:ring-teal-500">
    <span>💼 Dietas</span>
</label>
