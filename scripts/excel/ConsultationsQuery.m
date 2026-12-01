// ============================================================================
// MWANGI WANGONDU & ASSOCIATES — POWER QUERY (M) INTEGRATION SPECIFICATION
// Target Application: Microsoft Excel (Desktop / Microsoft 365 / OneDrive)
// Authoritative Source: Mwangi Wangondu & Associates Consultations Ledger
// ============================================================================
// HOW TO CONFIGURE IN MICROSOFT EXCEL:
// 1. In Excel, open your Consultations workbook.
// 2. Go to the "Data" tab -> "Get Data" -> "From Other Sources" -> "Blank Query".
// 3. Click "Advanced Editor" in the Query Editor window.
// 4. Paste this M code block.
// 5. If using direct Web feed, verify the Google Sheet published CSV URL below:
//    In Google Sheets: File > Share > Publish to web > Select 'Consultations' > CSV > Publish.
// 6. Click "Done", then "Close & Load" into an Excel Table.
// 7. Right-click the query in Queries & Connections -> Properties -> Check "Refresh every 5 minutes".
// ============================================================================

let
    // 1. SOURCE: Google Sheets Published CSV Web Feed
    // (If using OneDrive local sync, change Web.Contents(SourceUrl) to File.Contents("C:\path\to\consultations.csv"))
    SourceUrl = "https://docs.google.com/spreadsheets/d/e/2PACX-1vTlej4TP7UJGdgxQa_Wo_sZwNY86L_mTByF5lzov2v8gFMNFq4Z7Mc2xO65lKbU-z2KDsSv6SJ7Ezkq/pub?output=csv",

    // 2. LOAD DATA: Uses Csv.Document with QuoteStyle.Csv to handle internal commas, quotes, and newlines
    SourceData = Csv.Document(
        Web.Contents(SourceUrl),
        [
            Delimiter = ",",
            Columns = 14,
            Encoding = 65001,
            QuoteStyle = QuoteStyle.Csv
        ]
    ),

    // 3. PROMOTE HEADERS: Uses row 1 as table column names
    PromotedHeaders = Table.PromoteHeaders(SourceData, [PromoteAllScalars = true]),

    // 4. CLEAN AND TRIM TEXT: Strips leading/trailing whitespace across identity columns
    CleanedColumns = Table.TransformColumns(PromotedHeaders, {
        {"Reference Code", Text.Trim, type text},
        {"Full Name", Text.Trim, type text},
        {"Email Address", Text.Trim, type text},
        {"Telephone / WhatsApp", Text.Trim, type text}
    }),

    // 5. ENFORCE DATA TYPES: Preserves string format for phone numbers (prevents stripping leading + or 0)
    TypedTable = Table.TransformColumnTypes(CleanedColumns, {
        {"Reference Code", type text},
        {"Timestamp (UTC)", type text},
        {"Full Name", type text},
        {"Email Address", type text},
        {"Telephone / WhatsApp", type text},
        {"Company / Organization", type text},
        {"Industry Sector", type text},
        {"Primary Service Area", type text},
        {"Consultation Format", type text},
        {"Preferred Date", type text},
        {"Time Window", type text},
        {"Scope Description", type text},
        {"Booking Status", type text},
        {"Source Channel", type text}
    }),

    // 6. DEDUPLICATION: Ensures every booking reference appears exactly once in the Excel ledger
    DeduplicatedRows = Table.Distinct(TypedTable, {"Reference Code"}),

    // 7. CHRONOLOGICAL SORT: Orders newest bookings at the top by UTC timestamp
    SortedByTimestamp = Table.Sort(DeduplicatedRows, {{"Timestamp (UTC)", Order.Descending}})
in
    SortedByTimestamp

