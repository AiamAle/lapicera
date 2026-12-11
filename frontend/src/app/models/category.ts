export type Department = 'papeleria' | 'consumibles' | 'calceteria' | 'textil' | 'regalos';

export interface Category {
  id: number;
  name: string;
  department: Department;
}

/** Orden en el que se muestran los ramos — ej. para agrupar el selector de categoría en Productos. */
export const DEPARTMENT_ORDER: Department[] = ['papeleria', 'consumibles', 'calceteria', 'textil', 'regalos'];

export const DEPARTMENT_LABELS: Record<Department, string> = {
  papeleria: 'Papelería',
  consumibles: 'Consumibles',
  calceteria: 'Calcetería',
  textil: 'Textil',
  regalos: 'Regalos',
};

export function departmentLabel(department: Department): string {
  return DEPARTMENT_LABELS[department] ?? department;
}
