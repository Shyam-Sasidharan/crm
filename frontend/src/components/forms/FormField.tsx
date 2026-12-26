import * as React from 'react';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

interface FormFieldProps {
  label: string;
  htmlFor?: string;
  error?: string;
  hint?: string;
  required?: boolean;
  className?: string;
  children: React.ReactNode;
}

export function FormField({
  label,
  htmlFor,
  error,
  hint,
  required,
  className,
  children,
}: FormFieldProps) {
  const generatedId = htmlFor ?? `field-${label.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`;
  const child = React.Children.only(children) as React.ReactElement<Record<string, unknown>>;
  const describedBy = error ? `${generatedId}-error` : hint ? `${generatedId}-hint` : undefined;
  const canLabelChild = Boolean(child.props.id) || typeof child.type !== 'string' || ['input', 'select', 'textarea'].includes(child.type);
  const control = canLabelChild ? React.cloneElement(child, {
    id: child.props.id ?? generatedId,
    'aria-required': required || undefined,
    'aria-invalid': error ? true : undefined,
    'aria-describedby': describedBy,
  }) : child;
  return (
    <div className={cn('space-y-1.5', className)}>
      <Label htmlFor={generatedId}>
        {label}
        {required && (
          <span className="ml-0.5 text-danger" aria-hidden="true">
            *
          </span>
        )}
      </Label>
      {control}
      {hint && !error && <p id={`${generatedId}-hint`} className="text-xs text-muted-foreground">{hint}</p>}
      {error && (
        <p id={`${generatedId}-error`} role="alert" className="text-xs font-medium text-danger">
          {error}
        </p>
      )}
    </div>
  );
}
