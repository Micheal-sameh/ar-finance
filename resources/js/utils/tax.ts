/**
 * VAT is hidden: no VAT Return in the menu and no tax inputs on forms. A
 * document that already charges tax still shows it, so its totals add up.
 * Set to true to bring VAT back.
 */
export const SHOW_VAT: boolean = false;

export function showsTax(lines: ReadonlyArray<{ tax_rate: string | number }>): boolean {
    return SHOW_VAT || lines.some((line) => Number(line.tax_rate) > 0);
}
