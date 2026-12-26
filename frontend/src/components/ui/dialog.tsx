import * as React from 'react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { cn } from '@/lib/utils';

/** True while DialogPresence plays the exit of a dialog that its parent has already dropped. */
export const DialogClosingContext = React.createContext(false);
const DialogOpenContext = React.createContext(true);

export function Dialog({ open, children, ...props }: React.ComponentPropsWithoutRef<typeof DialogPrimitive.Root>) {
  const closing = React.useContext(DialogClosingContext);
  const isOpen = closing ? false : open;
  return (
    <DialogOpenContext.Provider value={isOpen !== false}>
      <DialogPrimitive.Root open={isOpen} {...props}>{children}</DialogPrimitive.Root>
    </DialogOpenContext.Provider>
  );
}

/** Pages clear a dialog's data as they close it, so a closing dialog keeps showing what it last said. */
const HeldWhileClosing = React.memo(
  ({ children }: { open: boolean; children: React.ReactNode }) => <>{children}</>,
  (_, next) => !next.open,
);
HeldWhileClosing.displayName = 'HeldWhileClosing';

/** A dialog that is fading out must not act twice, for example on a second click or Enter. */
const ignore = (event: React.SyntheticEvent) => {
  event.preventDefault();
  event.stopPropagation();
};

export const DialogTrigger = DialogPrimitive.Trigger;
export const DialogPortal = DialogPrimitive.Portal;
export const DialogClose = DialogPrimitive.Close;

export const DialogOverlay = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Overlay>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Overlay>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Overlay
    ref={ref}
    className={cn('fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-[1px] data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out', className)}
    {...props}
  />
));
DialogOverlay.displayName = DialogPrimitive.Overlay.displayName;

export const DialogContent = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Content>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Content>
>(({ className, children, onOpenAutoFocus, onCloseAutoFocus, ...props }, ref) => {
  // Dialogs opened from state have no Radix trigger, so remember what had focus and give it back on close.
  const open = React.useContext(DialogOpenContext);
  const opener = React.useRef<Element | null>(null);
  return (
  <DialogPortal>
    <DialogOverlay />
    <DialogPrimitive.Content
      ref={ref}
      onOpenAutoFocus={(event) => {
        opener.current = document.activeElement;
        onOpenAutoFocus?.(event);
      }}
      onCloseAutoFocus={(event) => {
        onCloseAutoFocus?.(event);
        if (!event.defaultPrevented && opener.current instanceof HTMLElement && opener.current !== document.body && opener.current.isConnected) {
          event.preventDefault();
          opener.current.focus();
        }
      }}
      className={cn(
        'fixed left-1/2 top-1/2 z-50 grid max-h-[90vh] w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 gap-4 overflow-y-auto rounded-lg border border-border bg-surface p-6 text-foreground shadow-lg data-[state=open]:animate-pop-in data-[state=closed]:pointer-events-none data-[state=closed]:animate-pop-out focus:outline-none',
        className,
      )}
      {...props}
      {...(!open && { onClickCapture: ignore, onKeyDownCapture: ignore, onSubmitCapture: ignore })}
    >
      <HeldWhileClosing open={open}>{children}</HeldWhileClosing>
      <DialogPrimitive.Close
        className="absolute right-4 top-4 rounded-md p-1 text-muted-foreground transition-colors hover:bg-surface-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/40"
        aria-label="Close dialog"
      >
        <X className="h-4 w-4" />
      </DialogPrimitive.Close>
    </DialogPrimitive.Content>
  </DialogPortal>
  );
});
DialogContent.displayName = DialogPrimitive.Content.displayName;

export function DialogHeader({ className, ...props }: React.HTMLAttributes<HTMLDivElement>) {
  return <div className={cn('flex flex-col space-y-1.5 pr-6 text-left', className)} {...props} />;
}

export const DialogTitle = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Title>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Title>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Title
    ref={ref}
    className={cn('text-lg font-semibold leading-none tracking-tight', className)}
    {...props}
  />
));
DialogTitle.displayName = DialogPrimitive.Title.displayName;

export const DialogDescription = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Description>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Description>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Description
    ref={ref}
    className={cn('text-sm text-muted-foreground', className)}
    {...props}
  />
));
DialogDescription.displayName = DialogPrimitive.Description.displayName;

export function DialogFooter({ className, ...props }: React.HTMLAttributes<HTMLDivElement>) {
  return (
    <div
      className={cn('flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end', className)}
      {...props}
    />
  );
}
