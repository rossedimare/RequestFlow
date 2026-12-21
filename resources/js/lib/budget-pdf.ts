import type { jsPDF } from 'jspdf';
import type { BudgetFilters, BudgetMetrics } from '@/types/budget';
import type {
    ServiceRequest,
    ServiceRequestSort,
} from '@/types/service-request';
import type { BudgetBreakdownItem } from '@/components/budgets/budget-breakdown';
import {
    FALLBACK_BAR_COLOR,
    PRIORITY_APPEARANCE,
    STATUS_APPEARANCE,
} from '@/config/service-request-appearance';
import { dateFormat, formatBudgetCurrency } from '@/lib/formatters';
import type { RequestAppearance } from '@/config/service-request-appearance';

export class UnsupportedPdfCharactersError extends Error {
    constructor() {
        super(
            'Some characters are not supported by the PDF font. Please use Print instead.',
        );

        this.name = 'UnsupportedPdfCharactersError';
    }
}

export type BudgetPdfData = {
    serviceRequests: ServiceRequest[];
    generatedAt: string;
    filters: BudgetFilters;
    sort: ServiceRequestSort;
    metrics: BudgetMetrics;
    budgetByStatus: BudgetBreakdownItem[];
    budgetByPriority: BudgetBreakdownItem[];
};

const amountFormat = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

const generatedAtFormat = new Intl.DateTimeFormat('en-US', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

function formatLabel(value: string): string {
    const label = value.replaceAll('_', ' ');

    return label.charAt(0).toUpperCase() + label.slice(1);
}

function drawFilters(
    doc: jsPDF,
    filters: BudgetFilters,
    sort: ServiceRequestSort,
    startY: number,
): number {
    const margin = 10;
    const padding = 3;
    const gap = 3;
    const width = doc.internal.pageSize.getWidth() - margin * 2;
    const columnWidth = (width - padding * 2 - gap * 3) / 4;

    const items: { label: string; value: string }[] = [];

    if (filters.search) {
        items.push({
            label: 'Search',
            value: filters.search,
        });
    }

    if (filters.status) {
        items.push({
            label: 'Status',
            value: formatLabel(filters.status),
        });
    }

    if (filters.priority) {
        items.push({
            label: 'Priority',
            value: formatLabel(filters.priority),
        });
    }

    if (filters.date_from) {
        items.push({
            label: 'Date from',
            value: filters.date_from,
        });
    }

    if (filters.date_to) {
        items.push({
            label: 'Date to',
            value: filters.date_to,
        });
    }

    if (filters.min_amount != null) {
        items.push({
            label: 'Min. budget',
            value: formatBudgetCurrency(String(filters.min_amount)),
        });
    }

    if (filters.max_amount != null) {
        items.push({
            label: 'Max. budget',
            value: formatBudgetCurrency(String(filters.max_amount)),
        });
    }

    doc.setFont('NotoSans', 'bold');
    doc.setFontSize(10);
    doc.setTextColor(17, 24, 39);
    doc.text('Applied Filters', margin + padding, startY + 6);

    let y = startY + 12;

    if (items.length === 0) {
        doc.setFont('NotoSans', 'normal');
        doc.setFontSize(8);
        doc.setTextColor(107, 114, 128);
        doc.text('No filters applied.', margin + padding, y);

        y += 6;
    }

    for (let i = 0; i < items.length; i += 4) {
        const row = items.slice(i, i + 4);
        let rowHeight = 0;

        row.forEach((item, column) => {
            const x = margin + padding + column * (columnWidth + gap);

            doc.setFont('NotoSans', 'normal');
            doc.setFontSize(8);
            doc.setTextColor(107, 114, 128);
            doc.text(item.label, x, y);

            doc.setFont('NotoSans', 'bold');
            doc.setTextColor(55, 65, 81);

            const lines = doc.splitTextToSize(
                item.value,
                columnWidth,
            ) as string[];

            doc.text(lines, x, y + 4);

            rowHeight = Math.max(rowHeight, 4 + lines.length * 3.5);
        });

        y += rowHeight + 3;
    }

    const sortLabels: Record<ServiceRequestSort['column'], string> = {
        title: 'Title',
        status: 'Status',
        priority: 'Priority',
        created_by: 'Created by',
        amount_usd: 'Original Budget (USD)',
        created_at: 'Created',
    };

    const direction = sort.direction === 'asc' ? 'Ascending' : 'Descending';

    doc.setDrawColor(229, 231, 235);
    doc.setLineWidth(0.2);

    doc.line(margin + padding, y, margin + width - padding, y);

    y += 5;

    doc.setFont('NotoSans', 'normal');
    doc.setFontSize(8);
    doc.setTextColor(55, 65, 81);

    doc.text(
        `Sorted by: ${sortLabels[sort.column]} (${direction})`,
        margin + padding,
        y,
    );

    const endY = y + padding;

    doc.roundedRect(margin, startY, width, endY - startY, 2, 2, 'S');

    return endY;
}

function drawMetrics(
    doc: jsPDF,
    metrics: BudgetMetrics,
    startY: number,
): number {
    const margin = 10;
    const padding = 3;
    const gap = 2;
    const height = 28;

    const width = doc.internal.pageSize.getWidth() - margin * 2;
    const cardWidth = (width - gap * 3) / 4;
    const contentWidth = cardWidth - padding * 2;

    const cards = [
        {
            label: 'Total Budget',
            value: formatBudgetCurrency(metrics.totalBudget),
            description: 'Total original budget',
        },
        {
            label: 'Budgeted Requests',
            value: String(metrics.budgetedRequestsCount),
            description: 'Requests with a positive budget',
        },
        {
            label: 'Active Budget',
            value: formatBudgetCurrency(metrics.activeBudget),
            description: 'Open and in-progress requests',
        },
        {
            label: 'Average Budget',
            value: formatBudgetCurrency(metrics.averageBudget),
            description: 'Average budget per request',
        },
    ];

    cards.forEach((card, index) => {
        const x = margin + index * (cardWidth + gap);
        const textX = x + padding;

        // Card border
        doc.setDrawColor(229, 231, 235);
        doc.setLineWidth(0.2);

        doc.roundedRect(x, startY, cardWidth, height, 2, 2, 'S');

        // Card label
        doc.setFont('NotoSans', 'bold');
        doc.setFontSize(9);
        doc.setTextColor(55, 65, 81);
        doc.text(card.label, textX, startY + 6);

        // Card value
        doc.setFontSize(12);
        doc.setTextColor(17, 24, 39);

        const textWidth = doc.getTextWidth(card.value);

        if (textWidth > contentWidth) {
            doc.setFontSize((12 * contentWidth) / textWidth);
        }

        doc.text(card.value, textX, startY + 14);

        // Card description
        doc.setFont('NotoSans', 'normal');
        doc.setFontSize(7.5);
        doc.setTextColor(107, 114, 128);

        const lines = doc.splitTextToSize(
            card.description,
            contentWidth,
        ) as string[];

        doc.text(lines, textX, startY + 21);
    });

    return startY + height;
}

function drawBreakdown(
    doc: jsPDF,
    title: string,
    items: BudgetBreakdownItem[],
    totalBudget: string,
    appearance: Partial<Record<string, RequestAppearance>>,
    x: number,
    startY: number,
    width: number,
    height: number,
): void {
    const padding = 3;
    const contentWidth = width - padding * 2;
    const trackWidth = contentWidth - 16;
    const trackHeight = 2;
    const total = Number(totalBudget);

    // Chart border
    doc.setDrawColor(229, 231, 235);
    doc.setLineWidth(0.2);

    doc.roundedRect(x, startY, width, height, 2, 2, 'S');

    // Chart heading
    doc.setFont('NotoSans', 'bold');
    doc.setFontSize(10);
    doc.setTextColor(17, 24, 39);
    doc.text(title, x + padding, startY + 6);

    if (items.length === 0) {
        doc.setFont('NotoSans', 'normal');
        doc.setFontSize(8);
        doc.setTextColor(107, 114, 128);

        doc.text('No budget data available.', x + padding, startY + 13);

        return;
    }

    items.forEach((item, index) => {
        const y = startY + 13 + index * 11;
        const amount = Number(item.total);

        const percentage = total > 0 ? (amount / total) * 100 : 0;

        const barWidth =
            (trackWidth * Math.min(100, Math.max(0, percentage))) / 100;

        const color = appearance[item.value]?.barColor ?? FALLBACK_BAR_COLOR;

        // Item label
        doc.setFont('NotoSans', 'normal');
        doc.setFontSize(8);
        doc.setTextColor(55, 65, 81);
        doc.text(formatLabel(item.value), x + padding, y);

        // Budget amount
        doc.setFont('NotoSans', 'bold');

        doc.text(`$${amountFormat.format(amount)}`, x + width - padding, y, {
            align: 'right',
        });

        // Background track
        doc.setFillColor(229, 231, 235);

        doc.rect(x + padding, y + 3, trackWidth, trackHeight, 'F');

        // Colored bar
        if (barWidth > 0) {
            doc.setFillColor(...color);

            doc.rect(x + padding, y + 3, barWidth, trackHeight, 'F');
        }

        // Percentage
        doc.setFont('NotoSans', 'normal');
        doc.setFontSize(7.5);
        doc.setTextColor(107, 114, 128);

        doc.text(`${percentage.toFixed(1)}%`, x + width - padding, y + 5, {
            align: 'right',
        });
    });
}

function drawCharts(
    doc: jsPDF,
    budgetByStatus: BudgetBreakdownItem[],
    budgetByPriority: BudgetBreakdownItem[],
    totalBudget: string,
    startY: number,
): number {
    const margin = 10;
    const gap = 2;

    const width = doc.internal.pageSize.getWidth() - margin * 2;

    const chartWidth = (width - gap) / 2;

    const maxItems = Math.max(
        budgetByStatus.length,
        budgetByPriority.length,
        1,
    );

    const height = 12 + maxItems * 11;

    drawBreakdown(
        doc,
        'Budget by Status',
        budgetByStatus,
        totalBudget,
        STATUS_APPEARANCE,
        margin,
        startY,
        chartWidth,
        height,
    );

    drawBreakdown(
        doc,
        'Budget by Priority',
        budgetByPriority,
        totalBudget,
        PRIORITY_APPEARANCE,
        margin + chartWidth + gap,
        startY,
        chartWidth,
        height,
    );

    return startY + height;
}

function drawPageFooters(doc: jsPDF): void {
    const margin = 10;
    const totalPages = doc.getNumberOfPages();

    for (let page = 1; page <= totalPages; page++) {
        doc.setPage(page);

        const pageWidth = doc.internal.pageSize.getWidth();
        const pageHeight = doc.internal.pageSize.getHeight();
        const footerY = pageHeight - 6;

        // Separator
        doc.setDrawColor(229, 231, 235);
        doc.setLineWidth(0.2);

        doc.line(margin, footerY - 4, pageWidth - margin, footerY - 4);

        // Footer text
        doc.setFont('NotoSans', 'normal');
        doc.setFontSize(8);
        doc.setTextColor(107, 114, 128);

        doc.text('RequestFlow', margin, footerY);

        doc.text(`Page ${page} of ${totalPages}`, pageWidth - margin, footerY, {
            align: 'right',
        });
    }
}

async function loadFont(url: string): Promise<string> {
    const response = await fetch(url);

    if (!response.ok) {
        throw new Error('Unable to load PDF font.');
    }

    const buffer = await response.arrayBuffer();
    const bytes = new Uint8Array(buffer);

    let binary = '';

    for (const byte of bytes) {
        binary += String.fromCharCode(byte);
    }

    return btoa(binary);
}

async function registerPdfFonts(doc: jsPDF): Promise<void> {
    const [regular, bold] = await Promise.all([
        loadFont('/fonts/pdf/NotoSans-Regular.ttf'),
        loadFont('/fonts/pdf/NotoSans-Bold.ttf'),
    ]);

    doc.addFileToVFS('NotoSans-Regular.ttf', regular);
    doc.addFont('NotoSans-Regular.ttf', 'NotoSans', 'normal');

    doc.addFileToVFS('NotoSans-Bold.ttf', bold);
    doc.addFont('NotoSans-Bold.ttf', 'NotoSans', 'bold');
}

function validatePdfText(
    doc: jsPDF,
    texts: string[],
    fontStyle: 'normal' | 'bold',
): void {
    doc.setFont('NotoSans', fontStyle);

    const metadata = doc.getFont().metadata as
        | {
              characterToGlyph?: (codePoint: number) => number;
          }
        | undefined;

    if (typeof metadata?.characterToGlyph !== 'function') {
        throw new Error('Unable to validate PDF font.');
    }

    for (const text of texts) {
        for (const character of text) {
            if (character === '\n' || character === '\r') {
                continue;
            }

            const codePoint = character.codePointAt(0) ?? 0;

            if (codePoint > 0xffff || !metadata.characterToGlyph(codePoint)) {
                throw new UnsupportedPdfCharactersError();
            }
        }
    }
}

export async function downloadBudgetPdf({
    serviceRequests,
    generatedAt,
    filters,
    sort,
    metrics,
    budgetByStatus,
    budgetByPriority,
}: BudgetPdfData): Promise<void> {
    const [{ jsPDF }, { autoTable }] = await Promise.all([
        import('jspdf'),
        import('jspdf-autotable'),
    ]);

    const doc = new jsPDF({
        orientation: 'portrait',
        unit: 'mm',
        format: 'a4',
        putOnlyUsedFonts: true,
    });

    await registerPdfFonts(doc);

    validatePdfText(
        doc,
        serviceRequests.map((request) => request.title),
        'normal',
    );

    validatePdfText(doc, [filters.search ?? ''], 'bold');

    const margin = 10;
    const pageWidth = doc.internal.pageSize.getWidth();

    // Report header
    doc.setFont('NotoSans', 'bold');
    doc.setFontSize(16);
    doc.setTextColor(17, 24, 39);
    doc.text('Budgets', margin, 16);

    doc.setFont('NotoSans', 'normal');
    doc.setFontSize(9);
    doc.setTextColor(107, 114, 128);

    doc.text('Monitor and analyze service request budgets.', margin, 23);

    doc.text(
        `Generated: ${generatedAtFormat.format(new Date(generatedAt))}`,
        pageWidth - margin,
        23,
        { align: 'right' },
    );

    const filtersEndY = drawFilters(doc, filters, sort, 30);

    const metricsEndY = drawMetrics(doc, metrics, filtersEndY + 4);

    const chartsEndY = drawCharts(
        doc,
        budgetByStatus,
        budgetByPriority,
        metrics.totalBudget,
        metricsEndY + 4,
    );

    const tableHeadingY = chartsEndY + 8;

    // Table heading
    doc.setFont('NotoSans', 'bold');
    doc.setFontSize(12);
    doc.setTextColor(17, 24, 39);
    doc.text('Budgeted Requests', margin, tableHeadingY);

    // Report rows
    const rows = serviceRequests.map((request) => [
        request.title,
        formatLabel(request.status),
        formatLabel(request.priority),
        amountFormat.format(Number(request.amount_usd)),
        request.created_at
            ? dateFormat.format(new Date(request.created_at))
            : '',
    ]);

    autoTable(doc, {
        startY: tableHeadingY + 5,
        margin: {
            top: 10,
            right: 10,
            bottom: 12,
            left: 10,
        },
        head: [
            ['Title', 'Status', 'Priority', 'Original Budget (USD)', 'Created'],
        ],
        body: rows.length
            ? rows
            : [
                  [
                      {
                          content: 'No budgeted requests.',
                          colSpan: 5,
                      },
                  ],
              ],
        foot: [
            [
                {
                    content: `Total budgeted requests: ${serviceRequests.length}`,
                    colSpan: 5,
                },
            ],
        ],
        showHead: 'everyPage',
        showFoot: 'lastPage',
        theme: 'grid',
        styles: {
            font: 'NotoSans',
            fontSize: 8,
            cellPadding: 2,
            overflow: 'linebreak',
            valign: 'middle',
            textColor: [55, 65, 81],
            lineColor: [229, 231, 235],
            lineWidth: 0.1,
        },
        headStyles: {
            fillColor: [243, 244, 246],
            textColor: [17, 24, 39],
            fontStyle: 'bold',
        },
        footStyles: {
            fillColor: [255, 255, 255],
            textColor: [107, 114, 128],
            fontStyle: 'normal',
        },
        columnStyles: {
            0: { cellWidth: 70 },
            1: { cellWidth: 27 },
            2: { cellWidth: 23 },
            3: { cellWidth: 40, halign: 'right' },
            4: { cellWidth: 30 },
        },
        rowPageBreak: 'avoid',
    });

    drawPageFooters(doc);

    doc.save('budgets-report.pdf');
}
