#!/usr/bin/env swift
import Foundation
import CoreGraphics
import ImageIO
import PDFKit
import Vision

// Read-only demo: raw OCR and QR strings, not validated invoice fields. No network calls.
struct PageResult: Encodable {
    let page: Int
    let text: [String]
    let qr: [String]
}
enum ScanError: Error { case input, unreadable, pageLimit }
let maxPixels: CGFloat = 2400
let maxPages = 8

func scan(_ image: CGImage, page: Int) throws -> PageResult {
    let text = VNRecognizeTextRequest()
    text.recognitionLevel = .accurate
    let supported = (try? text.supportedRecognitionLanguages()) ?? []
    let preferred = ["el-GR", "en-US"].filter { supported.contains($0) }
    if !preferred.isEmpty { text.recognitionLanguages = preferred }
    let qr = VNDetectBarcodesRequest()
    qr.symbologies = [.qr]
    try VNImageRequestHandler(cgImage: image, options: [:]).perform([text, qr])
    return PageResult(
        page: page,
        text: (text.results ?? []).compactMap { $0.topCandidates(1).first?.string },
        qr: (qr.results ?? []).compactMap(\.payloadStringValue)
    )
}

func run() throws -> [PageResult] {
    guard CommandLine.arguments.count == 2 else { throw ScanError.input }
    let file = URL(fileURLWithPath: CommandLine.arguments[1])
    let size = try file.resourceValues(forKeys: [.fileSizeKey]).fileSize ?? 0
    guard size > 0 && size <= 10 * 1024 * 1024 else { throw ScanError.input }
    if file.pathExtension.lowercased() == "pdf", let pdf = PDFDocument(url: file) {
        guard pdf.pageCount > 0 && pdf.pageCount <= maxPages else { throw ScanError.pageLimit }
        return try (0..<pdf.pageCount).map { index in
            guard let page = pdf.page(at: index) else { throw ScanError.unreadable }
            let bounds = page.bounds(for: .mediaBox)
            let side = max(bounds.width, bounds.height)
            guard side > 0 && side.isFinite else { throw ScanError.unreadable }
            let fitted = page.thumbnail(of: CGSize(width: maxPixels * bounds.width / side, height: maxPixels * bounds.height / side), for: .mediaBox)
            var rect = CGRect(origin: .zero, size: fitted.size)
            guard let image = fitted.cgImage(forProposedRect: &rect, context: nil, hints: nil) else { throw ScanError.unreadable }
            return try scan(image, page: index+1)
        }
    }
    guard ["jpg", "jpeg", "png"].contains(file.pathExtension.lowercased()),
          let source = CGImageSourceCreateWithURL(file as CFURL, nil),
          let image = CGImageSourceCreateThumbnailAtIndex(source, 0, [
              kCGImageSourceCreateThumbnailFromImageAlways: true,
              kCGImageSourceCreateThumbnailWithTransform: true,
              kCGImageSourceThumbnailMaxPixelSize: Int(maxPixels)
          ] as CFDictionary) else { throw ScanError.unreadable }
    return [try scan(image, page: 1)]
}

do {
    let output = try run()
    let encoder = JSONEncoder()
    encoder.outputFormatting = [.prettyPrinted, .sortedKeys, .withoutEscapingSlashes]
    try FileHandle.standardOutput.write(contentsOf: encoder.encode(output))
    print("")
} catch {
    FileHandle.standardError.write(Data("Usage: swift scripts/invoiceai-local-scan.swift FILE.pdf|.png|.jpg (max 10 MB, up to 8 PDF pages). Could not scan input.\n".utf8))
    exit(1)
}
