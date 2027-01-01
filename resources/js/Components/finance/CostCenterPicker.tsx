import { useCostCenters } from '@/hooks/useCostCenters';
import { Select, type SelectProps } from '@/Components/ui/Select';
import type { CostCenterType } from '@/types/finance';

export interface CostCenterPickerProps extends Omit<SelectProps, 'value' | 'onChange'> {
    tenantId?: number | null;
    value: number | null;
    onChange: (costCenterId: number | null) => void;
    /** Only list centers of this type (e.g. profit centers for revenue lines). */
    filterType?: CostCenterType | null;
    /** Label of the empty option, e.g. "Use item default". */
    emptyLabel?: string;
}

const GROUPS: { type: CostCenterType; label: string }[] = [
    { type: 'profit', label: 'Profit centers' },
    { type: 'cost', label: 'Cost centers' },
];

/**
 * Cost-center tagging dropdown, fed by the shared useCostCenters() hook.
 * Cost centers are a short, flat-ish list per tenant, so a plain
 * dropdown is enough — no need for AccountPicker's searchable combobox treatment.
 */
export function CostCenterPicker({ value, onChange, filterType = null, tenantId = null, emptyLabel = 'No center', ...rest }: CostCenterPickerProps) {
    const { costCenters, loading } = useCostCenters(tenantId);

    return (
        <Select
            value={value ?? ''}
            onChange={(e) => onChange(e.target.value ? Number(e.target.value) : null)}
            {...rest}
        >
            <option value="">{loading ? 'Loading…' : emptyLabel}</option>
            {GROUPS.filter((group) => !filterType || group.type === filterType).map((group) => {
                const centers = costCenters.filter((center) => center.type === group.type);

                return (
                    centers.length > 0 && (
                        <optgroup key={group.type} label={group.label}>
                            {centers.map((center) => (
                                <option key={center.id} value={center.id}>
                                    {center.name}
                                </option>
                            ))}
                        </optgroup>
                    )
                );
            })}
        </Select>
    );
}
