import * as React from "react";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/Button";
import { adminCatalogService } from "@/services/admin-catalog.service";
import { useBulkUploadAdminCatalog } from "@/hooks/use-admin-catalog";
import { toast } from "@/stores/use-toast-store";

export interface AdminCatalogBulkUploadModalProps {
  isOpen: boolean;
  onClose: () => void;
  className?: string;
}

const FALLBACK_CSV_TEMPLATE =
  "\uFEFF" +
  [
    "name;price;original_price;status;categories;launcher;steam_url;description;game_account_username;game_account_password;is_subscription_supported",
    'Black Myth: Wukong;150000;350000;listing;Action, RPG;Steam;https://store.steampowered.com/app/2358720/Black_Myth_Wukong/;Akun sharing Gamezygo region Indonesia;wukong_acc01;PassWord123!;0',
    'Grand Theft Auto VI;350000;899000;pre-order;Action, Open World;Steam;;Pre-order antrian rilis Gamezygo;;;0',
  ].join("\r\n");

const ALLOWED_EXTENSIONS = [".csv", ".txt", ".xlsx", ".xls"];
const MAX_FILE_SIZE_BYTES = 10 * 1024 * 1024; // 10 MB

export function AdminCatalogBulkUploadModal({
  isOpen,
  onClose,
  className,
}: AdminCatalogBulkUploadModalProps) {
  const fileInputRef = React.useRef<HTMLInputElement>(null);
  const [selectedFile, setSelectedFile] = React.useState<File | null>(null);
  const [isDragging, setIsDragging] = React.useState(false);
  const [isDownloadingTemplate, setIsDownloadingTemplate] = React.useState(false);
  const [uploadResult, setUploadResult] = React.useState<{
    successCount: number;
    failedCount: number;
    errors: string[];
  } | null>(null);

  const bulkUploadMutation = useBulkUploadAdminCatalog();

  React.useEffect(() => {
    if (!isOpen) return;
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === "Escape" && !bulkUploadMutation.isPending) {
        onClose();
      }
    };
    window.addEventListener("keydown", handleKeyDown);
    return () => window.removeEventListener("keydown", handleKeyDown);
  }, [isOpen, onClose, bulkUploadMutation.isPending]);

  if (!isOpen) return null;

  const validateAndSetFile = (file: File | null) => {
    setUploadResult(null);
    if (!file) {
      setSelectedFile(null);
      return;
    }

    const lowerName = file.name.toLowerCase();
    const hasValidExt = ALLOWED_EXTENSIONS.some((ext) => lowerName.endsWith(ext));
    if (!hasValidExt) {
      toast.warning(
        "Format file harus .csv, .txt, .xlsx, atau .xls.",
        "Format Tidak Valid"
      );
      return;
    }

    if (file.size > MAX_FILE_SIZE_BYTES) {
      toast.warning("Ukuran file maksimal 10 MB.", "File Terlalu Besar");
      return;
    }

    setSelectedFile(file);
  };

  const handleDownloadTemplate = async () => {
    setIsDownloadingTemplate(true);
    try {
      const blob = await adminCatalogService.downloadBulkTemplate();
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = "product_import_template.csv";
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
    } catch {
      // Fallback to matching template CSV if endpoint is not yet deployed
      const blob = new Blob([FALLBACK_CSV_TEMPLATE], {
        type: "text/csv;charset=utf-8;",
      });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = "product_import_template.csv";
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
    } finally {
      setIsDownloadingTemplate(false);
    }
  };

  const handleSubmitUpload = async () => {
    if (!selectedFile) {
      toast.warning("Pilih file CSV atau Excel terlebih dahulu.", "Validasi");
      return;
    }

    try {
      const res = await bulkUploadMutation.mutateAsync(selectedFile);
      const successCount = Number(res?.data?.success_count ?? 0);
      const failedCount = Number(res?.data?.failed_count ?? 0);
      const rawErrors = Array.isArray(res?.data?.errors) ? res.data.errors : [];
      const parsedErrors = rawErrors.map((err) => {
        if (typeof err === "string") return err;
        const rowLabel = err.row ? `Baris ${err.row}` : "Baris";
        const nameLabel = err.name ? ` (${err.name})` : "";
        return `${rowLabel}${nameLabel}: ${err.message || "Gagal diproses"}`;
      });

      setUploadResult({
        successCount,
        failedCount,
        errors: parsedErrors,
      });

      if (failedCount === 0 && successCount > 0) {
        toast.success(
          `${successCount} produk & kredensial berhasil diimpor.`,
          "Bulk Import Berhasil"
        );
      } else if (successCount > 0 && failedCount > 0) {
        toast.warning(
          `${successCount} berhasil, ${failedCount} gagal diimpor. Periksa detail error di bawah.`,
          "Import Selesai Sebagian"
        );
      } else {
        toast.error(
          res?.message || "Tidak ada baris yang berhasil diimpor.",
          "Import Gagal"
        );
      }
    } catch (err: unknown) {
      const errData = (
        err as {
          response?: {
            data?: { message?: string; errors?: Record<string, string[]> };
          };
        }
      )?.response?.data;
      const firstFieldErr = errData?.errors
        ? Object.values(errData.errors)[0]?.[0]
        : undefined;
      toast.error(
        firstFieldErr ||
          errData?.message ||
          "Gagal mengunggah file bulk import ke server.",
        "Upload Gagal"
      );
    }
  };

  const handleClose = () => {
    if (bulkUploadMutation.isPending) return;
    setSelectedFile(null);
    setUploadResult(null);
    onClose();
  };

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="bulk-upload-modal-title"
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-xs animate-in fade-in duration-150 select-none font-sans"
      onClick={(e) => {
        if (e.target === e.currentTarget) handleClose();
      }}
    >
      <div
        className={cn(
          "w-[580px] max-w-[95vw] rounded-xl bg-deep-blue-950 border border-deep-blue-700 p-6 shadow-2xl space-y-5 text-left max-h-[90vh] overflow-y-auto",
          className
        )}
      >
        {/* Header */}
        <div className="flex items-start justify-between gap-4 border-b border-white/10 pb-4">
          <div className="space-y-1">
            <h3
              id="bulk-upload-modal-title"
              className="text-lg font-bold text-white tracking-tight"
            >
              Bulk Import Produk &amp; Kredensial
            </h3>
            <p className="text-label-xs text-gray-400">
              Unggah file CSV atau Excel (.csv, .xlsx, .xls, maks. 10 MB) untuk menambahkan banyak produk dan akun sekaligus.
            </p>
          </div>
          <button
            type="button"
            onClick={handleClose}
            aria-label="Tutup modal"
            className="w-8 h-8 rounded-lg text-gray-400 hover:text-white hover:bg-white/5 flex items-center justify-center transition-colors cursor-pointer shrink-0"
          >
            <svg
              className="w-4 h-4"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth={2}
              strokeLinecap="round"
              strokeLinejoin="round"
            >
              <line x1="18" y1="6" x2="6" y2="18" />
              <line x1="6" y1="6" x2="18" y2="18" />
            </svg>
          </button>
        </div>

        {/* Template Download Bar */}
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-lg bg-deep-blue-900/80 border border-white/10">
          <div className="space-y-0.5 min-w-0">
            <p className="text-body-sm font-semibold text-gray-100">
              Template CSV Import
            </p>
            <p className="text-label-xs text-gray-400">
              Unduh template resmi agar format kolom sesuai dengan sistem backend.
            </p>
          </div>
          <Button
            type="button"
            variant="secondary"
            size="sm"
            isLoading={isDownloadingTemplate}
            onClick={handleDownloadTemplate}
            className="shrink-0 cursor-pointer"
          >
            Download Template
          </Button>
        </div>

        {/* File Dropzone */}
        <div
          onDragOver={(e) => {
            e.preventDefault();
            setIsDragging(true);
          }}
          onDragLeave={() => setIsDragging(false)}
          onDrop={(e) => {
            e.preventDefault();
            setIsDragging(false);
            const dropped = e.dataTransfer.files?.[0] ?? null;
            validateAndSetFile(dropped);
          }}
          onClick={() => fileInputRef.current?.click()}
          className={cn(
            "rounded-xl border-2 border-dashed p-6 flex flex-col items-center justify-center text-center gap-2.5 cursor-pointer transition-colors",
            isDragging
              ? "border-indigo-400 bg-indigo-500/10"
              : "border-white/15 bg-deep-blue-900/50 hover:border-white/30 hover:bg-deep-blue-900/80"
          )}
        >
          <input
            ref={fileInputRef}
            type="file"
            accept=".csv,.txt,.xlsx,.xls"
            className="hidden"
            onChange={(e) => {
              validateAndSetFile(e.target.files?.[0] ?? null);
              e.target.value = "";
            }}
          />
          <div className="w-11 h-11 rounded-lg bg-indigo-500/15 border border-indigo-400/30 flex items-center justify-center text-indigo-300">
            <svg
              className="w-5 h-5"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth={2}
              strokeLinecap="round"
              strokeLinejoin="round"
            >
              <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
              <polyline points="17 8 12 3 7 8" />
              <line x1="12" y1="3" x2="12" y2="15" />
            </svg>
          </div>
          {selectedFile ? (
            <div className="space-y-1">
              <p className="text-body-sm font-semibold text-white break-all">
                {selectedFile.name}
              </p>
              <p className="text-label-xs text-emerald-400">
                {(selectedFile.size / 1024).toFixed(1)} KB — Klik untuk mengganti file
              </p>
            </div>
          ) : (
            <div className="space-y-1">
              <p className="text-body-sm font-semibold text-gray-100">
                Klik untuk memilih file atau seret ke sini
              </p>
              <p className="text-label-xs text-gray-400">
                Mendukung .csv, .txt, .xlsx, .xls (maksimal 10 MB)
              </p>
            </div>
          )}
        </div>

        {/* Upload Result Summary */}
        {uploadResult && (
          <div className="rounded-lg border border-white/10 bg-deep-blue-900/70 p-4 space-y-2.5">
            <div className="flex items-center gap-4 text-body-sm">
              <span className="font-semibold text-emerald-400">
                Berhasil: {uploadResult.successCount}
              </span>
              <span className="font-semibold text-rose-400">
                Gagal: {uploadResult.failedCount}
              </span>
            </div>
            {uploadResult.errors.length > 0 && (
              <ul className="max-h-36 overflow-y-auto space-y-1 text-label-xs text-rose-300 list-disc pl-4">
                {uploadResult.errors.map((errMsg, idx) => (
                  <li key={`bulk-err-${idx}`}>{errMsg}</li>
                ))}
              </ul>
            )}
          </div>
        )}

        {/* Footer Actions */}
        <div className="flex items-center justify-end gap-3 pt-2 border-t border-white/10">
          <Button
            type="button"
            variant="secondary"
            size="sm"
            disabled={bulkUploadMutation.isPending}
            onClick={handleClose}
            className="cursor-pointer"
          >
            Tutup
          </Button>
          <Button
            type="button"
            variant="primary"
            size="sm"
            isLoading={bulkUploadMutation.isPending}
            disabled={!selectedFile}
            onClick={handleSubmitUpload}
            className="cursor-pointer"
          >
            Mulai Import
          </Button>
        </div>
      </div>
    </div>
  );
}
