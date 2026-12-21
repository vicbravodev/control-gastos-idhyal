import { AppShell } from '@/components/app-shell';
import type { AppLayoutProps } from '@/types';

export default ({ children, breadcrumbs }: AppLayoutProps) => (
    <AppShell breadcrumbs={breadcrumbs}>{children}</AppShell>
);
